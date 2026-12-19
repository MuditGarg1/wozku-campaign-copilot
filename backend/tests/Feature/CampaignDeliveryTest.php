<?php

namespace Tests\Feature;

use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Enums\DispatchStatus;
use App\Jobs\SendCampaignJob;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignDispatch;
use App\Models\CampaignRecipient;
use App\Models\User;
use App\Services\CampaignDeliveryService;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmResponse;
use App\Services\Llm\LlmToolCall;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
    }

    public function test_unapproved_draft_cannot_be_queued_and_cross_brand_send_is_rejected(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);

        $techAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();
        $draft = Campaign::forBrand($techAdmin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();
        $approved = Campaign::forBrand($techAdmin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();

        $this->actingAs($techAdmin)
            ->postJson("/api/campaigns/{$draft->id}/send")
            ->assertStatus(422)
            ->assertJsonPath('code', 'approval_required');

        $this->actingAs($growthAdmin)
            ->postJson("/api/campaigns/{$approved->id}/send")
            ->assertStatus(404);

        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_approved_campaign_is_queued_and_duplicate_requests_do_not_duplicate_dispatch(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $approved = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();

        $first = $this->actingAs($admin)
            ->postJson("/api/campaigns/{$approved->id}/send")
            ->assertStatus(202)
            ->assertJsonPath('code', 'queued')
            ->assertJsonPath('data.delivery_status', 'queued')
            ->assertJsonPath('data.campaign_status', 'approved');

        $dispatchId = $first->json('data.dispatch_id');
        Queue::assertPushed(SendCampaignJob::class, fn (SendCampaignJob $job): bool => $job->dispatchId === $dispatchId);

        // Duplicate send request returns already_queued without dispatching another job
        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$approved->id}/send")
            ->assertStatus(200)
            ->assertJsonPath('code', 'already_queued')
            ->assertJsonPath('data.dispatch_id', $dispatchId);

        Queue::assertPushed(SendCampaignJob::class, 1);
    }

    public function test_job_executes_without_session_is_idempotent_and_finalizes_campaign_as_sent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $approved = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();
        $recipientCount = CampaignRecipient::where('campaign_id', $approved->id)->count();

        // Pre-seed 2 already-delivered recipients to simulate resuming after partial failure
        $existingRecipients = CampaignRecipient::where('campaign_id', $approved->id)->orderBy('participant_id')->take(2)->get();
        foreach ($existingRecipients as $r) {
            CampaignDelivery::create([
                'campaign_id' => $approved->id,
                'participant_id' => $r->participant_id,
                'delivered_at' => now()->subMinutes(5),
            ]);
        }

        Queue::fake();
        $res = $this->actingAs($admin)
            ->postJson("/api/campaigns/{$approved->id}/send")
            ->assertStatus(202);
        $dispatchId = $res->json('data.dispatch_id');

        // Execute job directly with no active auth guard (simulating worker process)
        $this->app['auth']->forgetGuards();
        app(CampaignDeliveryService::class)->processDispatch($dispatchId);

        // Re-running job creates zero duplicates
        app(CampaignDeliveryService::class)->processDispatch($dispatchId);

        $approved->refresh();
        $dispatch = CampaignDispatch::findOrFail($dispatchId);

        $this->assertSame(CampaignStatus::Sent, $approved->status);
        $this->assertNotNull($approved->sent_at);
        $this->assertSame(DispatchStatus::Completed, $dispatch->status);
        $this->assertSame($recipientCount, CampaignDelivery::where('campaign_id', $approved->id)->count());
        Mail::assertNothingSent();

        // Already sent cannot be resent
        $this->actingAs($admin)
            ->postJson("/api/campaigns/{$approved->id}/send")
            ->assertStatus(409)
            ->assertJsonPath('code', 'already_sent');

        // Delivery status endpoint reflects actual DB counts
        $this->actingAs($admin)
            ->getJson("/api/campaigns/{$approved->id}/delivery-status")
            ->assertStatus(200)
            ->assertJsonPath('data.delivery_status', 'completed')
            ->assertJsonPath('data.successful_simulated_deliveries', $recipientCount)
            ->assertJsonPath('data.remaining_recipients', 0)
            ->assertJsonPath('data.delivery_completion_percentage', 100);
    }

    public function test_failed_dispatch_preserves_completed_deliveries_and_does_not_mark_campaign_sent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $approved = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();
        $firstRecipient = CampaignRecipient::where('campaign_id', $approved->id)->firstOrFail();

        CampaignDelivery::create([
            'campaign_id' => $approved->id,
            'participant_id' => $firstRecipient->participant_id,
            'delivered_at' => now()->subMinute(),
        ]);

        Queue::fake();
        $res = $this->actingAs($admin)->postJson("/api/campaigns/{$approved->id}/send")->assertStatus(202);
        $dispatchId = $res->json('data.dispatch_id');

        app(CampaignDeliveryService::class)->markDispatchFailed($dispatchId, 'Simulated worker error');

        $approved->refresh();
        $dispatch = CampaignDispatch::findOrFail($dispatchId);
        $this->assertSame(CampaignStatus::Approved, $approved->status);
        $this->assertNull($approved->sent_at);
        $this->assertSame(DispatchStatus::Failed, $dispatch->status);
        $this->assertSame(1, CampaignDelivery::where('campaign_id', $approved->id)->count());

        $this->assertDatabaseHas('audit_logs', [
            'brand_id' => $admin->brand_id,
            'campaign_id' => $approved->id,
            'tool_name' => 'campaign_delivery_failed',
            'status' => AuditLogStatus::Failed->value,
        ]);
    }

    public function test_ai_send_campaign_tool_queues_approved_and_rejects_draft(): void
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
                            new LlmToolCall('c_draft', 'send_campaign', ['campaign_id' => $this->draftId], '{"campaign_id":'.$this->draftId.'}'),
                            new LlmToolCall('c_app', 'send_campaign', ['campaign_id' => $this->approvedId], '{"campaign_id":'.$this->approvedId.'}'),
                        ],
                        finishReason: 'tool_calls',
                    ),
                    default => new LlmResponse(content: 'Draft requires approval; approved campaign is queued.', finishReason: 'stop'),
                };
            }
        };
        $this->app->instance(LlmClientInterface::class, $fake);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Send both campaigns'])
            ->assertStatus(200)
            ->assertJsonPath('tool_executions.0.tool', 'send_campaign')
            ->assertJsonPath('tool_executions.0.status', 'rejected')
            ->assertJsonPath('tool_executions.1.tool', 'send_campaign')
            ->assertJsonPath('tool_executions.1.status', 'success')
            ->assertJsonPath('artifacts.1.type', 'campaign_delivery')
            ->assertJsonPath('artifacts.1.data.delivery_status', 'queued');

        $draft->refresh();
        $approved->refresh();
        $this->assertSame(CampaignStatus::Draft, $draft->status);
        $this->assertSame(CampaignStatus::Approved, $approved->status);
        Queue::assertPushed(SendCampaignJob::class, 1);
    }
}
