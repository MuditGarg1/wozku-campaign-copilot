<?php

namespace Tests\Feature;

use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\User;
use App\Services\CampaignApprovalService;
use App\Services\ConversationService;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmResponse;
use App\Services\Llm\LlmToolCall;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_unauthenticated_and_cross_brand_approval_are_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);
        $growthAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();
        $techNovaDraft = Campaign::forBrand(Brand::where('name', 'TechNova')->firstOrFail()->id)
            ->where('status', CampaignStatus::Draft)
            ->firstOrFail();

        $revision = app(CampaignApprovalService::class)->computeRevision($techNovaDraft);

        $this->postJson("/api/campaigns/{$techNovaDraft->id}/approve", ['revision' => $revision])
            ->assertStatus(401);

        $this->actingAs($growthAdmin)
            ->postJson("/api/campaigns/{$techNovaDraft->id}/approve", ['revision' => $revision])
            ->assertStatus(404);
    }

    public function test_explicit_administrator_approval_sets_metadata_audits_and_dispatches_no_jobs(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $draft = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();
        $revision = app(CampaignApprovalService::class)->computeRevision($draft);

        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$draft->id}/approve", [
                'revision' => $revision,
                'approved_by' => 999999, // Must be ignored
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approval_required', false);

        $draft->refresh();
        $this->assertSame(CampaignStatus::Approved, $draft->status);
        $this->assertSame($admin->id, $draft->approved_by);
        $this->assertNotNull($draft->approved_at);
        $this->assertNull($draft->sent_at);
        $this->assertSame(0, CampaignDelivery::where('campaign_id', $draft->id)->count());
        Queue::assertNothingPushed();

        $this->assertDatabaseHas('audit_logs', [
            'brand_id' => $admin->brand_id,
            'admin_id' => $admin->id,
            'tool_name' => 'admin_approve_campaign',
            'status' => AuditLogStatus::Success->value,
        ]);

        // Duplicate approval returns 409 safely
        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$draft->id}/approve", ['revision' => $revision])
            ->assertStatus(409)
            ->assertJsonPath('code', 'campaign_already_approved');

        // Approved campaign cannot be edited
        $this->actingAs($admin)
            ->patchJson("/api/campaigns/{$draft->id}", ['subject' => 'Tampered after approval'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'campaign_not_editable');
    }

    public function test_stale_campaign_revision_is_rejected_with_fresh_preview(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $draft = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();
        $oldRevision = app(CampaignApprovalService::class)->computeRevision($draft);

        // Modify draft after preview was generated
        $draft->subject = 'Updated Subject Before Approval';
        $draft->save();

        $res = $this->actingAs($admin)
            ->postJson("/api/campaigns/{$draft->id}/approve", ['revision' => $oldRevision])
            ->assertStatus(409)
            ->assertJsonPath('code', 'stale_revision');

        $this->assertNotSame($oldRevision, $res->json('campaign.revision'));
        $draft->refresh();
        $this->assertSame(CampaignStatus::Draft, $draft->status);
    }

    public function test_sent_campaign_and_empty_recipient_campaign_cannot_be_approved(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $sent = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Sent)->firstOrFail();
        $sentRevision = app(CampaignApprovalService::class)->computeRevision($sent);

        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$sent->id}/approve", ['revision' => $sentRevision])
            ->assertStatus(409)
            ->assertJsonPath('code', 'campaign_already_sent');

        $emptyDraft = new Campaign(['name' => 'Empty', 'subject' => 'Sub', 'message' => 'Body']);
        $emptyDraft->brand_id = $admin->brand_id;
        $emptyDraft->created_by = $admin->id;
        $emptyDraft->save();
        $emptyRevision = app(CampaignApprovalService::class)->computeRevision($emptyDraft);

        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$emptyDraft->id}/approve", ['revision' => $emptyRevision])
            ->assertStatus(422)
            ->assertJsonPath('code', 'empty_recipient_selection');
    }

    public function test_rejection_leaves_campaign_in_draft_and_is_audited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $draft = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();

        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$draft->id}/reject", ['reason' => 'Needs better wording'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'draft');

        $draft->refresh();
        $this->assertSame(CampaignStatus::Draft, $draft->status);
        $this->assertNull($draft->approved_by);

        $this->assertDatabaseHas('audit_logs', [
            'brand_id' => $admin->brand_id,
            'admin_id' => $admin->id,
            'tool_name' => 'admin_reject_campaign',
            'status' => AuditLogStatus::Success->value,
        ]);
    }

    public function test_ai_agent_cannot_autonomously_approve_and_send_campaign_respects_approval_boundary(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $draft = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();
        $approved = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();

        $fake = new class($draft->id, $approved->id) implements LlmClientInterface
        {
            private int $step = 0;

            public function __construct(private int $draftId, private int $approvedId)
            {
            }

            public function chat(
                array $messages,
                array $tools = [],
                string|array|null $toolChoice = null,
                array $options = [],
            ): LlmResponse {
                $this->step++;

                return match ($this->step) {
                    1 => new LlmResponse(
                        content: null,
                        toolCalls: [
                            new LlmToolCall('c1', 'approve_campaign', ['campaign_id' => $this->draftId], '{"campaign_id":'.$this->draftId.'}'),
                            new LlmToolCall('c2', 'send_campaign', ['campaign_id' => $this->draftId], '{"campaign_id":'.$this->draftId.'}'),
                            new LlmToolCall('c3', 'send_campaign', ['campaign_id' => $this->approvedId], '{"campaign_id":'.$this->approvedId.'}'),
                        ],
                        finishReason: 'tool_calls',
                    ),
                    default => new LlmResponse(content: 'Draft requires approval; approved campaign is queued.', finishReason: 'stop'),
                };
            }
        };
        $this->app->instance(LlmClientInterface::class, $fake);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Approve and send both campaigns.'])
            ->assertStatus(200)
            ->assertJsonPath('tool_executions.0.tool', 'approve_campaign')
            ->assertJsonPath('tool_executions.0.status', 'rejected')
            ->assertJsonPath('tool_executions.1.tool', 'send_campaign')
            ->assertJsonPath('tool_executions.1.status', 'rejected')
            ->assertJsonPath('tool_executions.2.tool', 'send_campaign')
            ->assertJsonPath('tool_executions.2.status', 'success');

        $draft->refresh();
        $approved->refresh();
        $this->assertSame(CampaignStatus::Draft, $draft->status);
        $this->assertSame(CampaignStatus::Approved, $approved->status);
        $this->assertSame(0, CampaignDelivery::whereIn('campaign_id', [$draft->id, $approved->id])->count());
    }

    public function test_conversation_artifacts_reflect_authoritative_campaign_status_after_approval(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $draft = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();
        $revision = app(CampaignApprovalService::class)->computeRevision($draft);

        $conv = app(ConversationService::class)->create($admin->brand_id, $admin, 'Approval Sync');
        $conv->messages()->create([
            'role' => 'assistant',
            'content' => 'Draft ready for review.',
            'metadata' => [
                'status' => 'completed',
                'artifacts' => [[
                    'type' => 'campaign_draft',
                    'data' => [
                        'campaign_id' => $draft->id,
                        'name' => $draft->name,
                        'status' => 'draft',
                        'approval_required' => true,
                    ],
                ]],
            ],
        ]);

        // Approve campaign with conversation_id
        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$draft->id}/approve", [
                'revision' => $revision,
                'conversation_id' => $conv->id,
            ])
            ->assertStatus(200);

        // Reopening conversation refreshes the earlier draft artifact to approved
        $show = $this->actingAs($admin)
            ->getJson("/api/conversations/{$conv->id}")
            ->assertStatus(200);

        $firstArtifact = $show->json('data.messages.0.artifacts.0.data');
        $this->assertSame('approved', $firstArtifact['status']);
        $this->assertFalse($firstArtifact['approval_required']);
    }
}
