<?php

namespace Tests\Feature;

use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Participant;
use App\Models\User;
use App\Services\ConversationService;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmResponse;
use App\Services\Llm\LlmToolCall;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConversationMemoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private ?object $activeFakeLlm = null;

    private function fakeLlmQueue(array $responses): object
    {
        if ($this->activeFakeLlm !== null) {
            $this->activeFakeLlm->reset($responses);

            return $this->activeFakeLlm;
        }

        $fake = new class($responses) implements LlmClientInterface
        {
            /** @var array<int, array<int, array<string, mixed>>> */
            public array $recordedMessages = [];

            private int $cursor = 0;

            public function __construct(private array $responses)
            {
            }

            public function reset(array $responses): void
            {
                $this->responses = $responses;
                $this->cursor = 0;
                $this->recordedMessages = [];
            }

            public function chat(
                array $messages,
                array $tools = [],
                string|array|null $toolChoice = null,
                array $options = [],
            ): LlmResponse {
                $this->recordedMessages[] = $messages;
                $next = $this->responses[$this->cursor] ?? throw new \RuntimeException('No more fake LLM responses.');
                $this->cursor++;

                if ($next instanceof \Throwable) {
                    throw $next;
                }

                return $next;
            }
        };

        $this->activeFakeLlm = $fake;
        $this->app->instance(LlmClientInterface::class, $fake);

        return $fake;
    }

    public function test_conversation_creation_listing_history_and_deletion_preserves_campaigns_and_audits(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();

        $createRes = $this->actingAs($admin)
            ->postJson('/api/conversations', ['title' => 'Q4 Outreach'])
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Q4 Outreach');

        $convId = $createRes->json('data.id');

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_s1',
                        name: 'search_participants',
                        arguments: ['event_period' => 'last_week', 'attendance_status' => 'attended', 'review_status' => 'not_reviewed'],
                        rawArguments: '{"event_period":"last_week","attendance_status":"attended","review_status":"not_reviewed"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'Found 8 participants.', finishReason: 'stop'),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'conversation_id' => $convId,
                'message' => 'Find last week unreviewed attendees',
            ])
            ->assertStatus(200)
            ->assertJsonPath('conversation_id', $convId);

        $campaignCountBefore = Campaign::forBrand($admin->brand_id)->count();
        $auditCountBefore = AuditLog::forBrand($admin->brand_id)->count();
        $this->assertGreaterThan(0, $auditCountBefore);

        $this->actingAs($admin)
            ->getJson('/api/conversations')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $convId);

        // Visible messages hide raw tool messages
        $showRes = $this->actingAs($admin)
            ->getJson("/api/conversations/{$convId}")
            ->assertStatus(200);
        $roles = collect($showRes->json('data.messages'))->pluck('role')->all();
        $this->assertSame(['user', 'assistant'], $roles);

        $this->actingAs($admin)
            ->deleteJson("/api/conversations/{$convId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('conversations', ['id' => $convId]);
        $this->assertSame($campaignCountBefore, Campaign::forBrand($admin->brand_id)->count());
        $this->assertSame($auditCountBefore, AuditLog::forBrand($admin->brand_id)->count());
    }

    public function test_cross_brand_and_cross_admin_conversation_access_is_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();

        $secondTechAdmin = new User([
            'name' => 'Second TechNova Admin',
            'email' => 'admin2@technova.example',
            'password' => Hash::make('password123'),
        ]);
        $secondTechAdmin->brand_id = $techNovaAdmin->brand_id;
        $secondTechAdmin->save();

        $conv = app(ConversationService::class)->create($techNovaAdmin->brand_id, $techNovaAdmin, 'Private Chat');

        // Cross-brand denied with 404
        $this->actingAs($growthAdmin)
            ->getJson("/api/conversations/{$conv->id}")
            ->assertStatus(404);
        $this->actingAs($growthAdmin)
            ->deleteJson("/api/conversations/{$conv->id}")
            ->assertStatus(404);

        // Same-brand different admin denied with 404
        $this->actingAs($secondTechAdmin)
            ->getJson("/api/conversations/{$conv->id}")
            ->assertStatus(404);
        $this->actingAs($secondTechAdmin)
            ->postJson('/api/agent/chat', [
                'conversation_id' => $conv->id,
                'message' => 'Hijack attempt',
            ])
            ->assertStatus(404);
    }

    public function test_follow_up_command_reuses_persisted_selection_and_creates_draft(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();

        // Turn 1: Search 18 attendees (> preview limit of 10)
        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_t1',
                        name: 'search_participants',
                        arguments: ['event_period' => 'last_week', 'attendance_status' => 'attended'],
                        rawArguments: '{"event_period":"last_week","attendance_status":"attended"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'I found 18 participants who attended last week.', finishReason: 'stop'),
        ]);

        $turn1 = $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Find everyone who attended last week.'])
            ->assertStatus(200)
            ->assertJsonPath('artifacts.0.data.total', 18);

        $convId = $turn1->json('conversation_id');

        // Turn 2: Follow-up "create a campaign for them" using persisted sel_1
        $fake2 = $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_t2',
                        name: 'create_campaign_draft',
                        arguments: [
                            'name' => 'Follow-up Campaign',
                            'subject' => 'Thanks for attending',
                            'message' => 'Here are the webinar resources.',
                            'selection_ref' => 'sel_1',
                        ],
                        rawArguments: '{"name":"Follow-up Campaign","subject":"Thanks for attending","message":"Here are the webinar resources.","selection_ref":"sel_1"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'Draft created for all 18 participants.', finishReason: 'stop'),
        ]);

        $turn2 = $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'conversation_id' => $convId,
                'message' => 'Create a campaign for them.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('artifacts.0.type', 'campaign_draft')
            ->assertJsonPath('artifacts.0.data.recipient_count', 18);

        // Verify system prompt received active conversation context
        $this->assertStringContainsString('sel_1', $fake2->recordedMessages[0][0]['content']);

        // Verify selection_ref cannot be reused in another conversation
        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_iso',
                        name: 'create_campaign_draft',
                        arguments: [
                            'name' => 'Leaked Draft',
                            'subject' => 'Sub',
                            'message' => 'Body',
                            'selection_ref' => 'sel_1',
                        ],
                        rawArguments: '{"name":"Leaked Draft","subject":"Sub","message":"Body","selection_ref":"sel_1"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'That selection reference is invalid.', finishReason: 'stop'),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Create draft using sel_1'])
            ->assertStatus(200)
            ->assertJsonPath('tool_executions.0.status', 'rejected');
    }

    public function test_follow_up_draft_update_and_details_using_campaign_context(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $draft = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();

        $conv = app(ConversationService::class)->create($admin->brand_id, $admin, 'Draft Edit');
        $conv->context = ['campaign_ids' => [$draft->id], 'latest_campaign_id' => $draft->id];
        $conv->save();

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_upd',
                        name: 'update_campaign_draft',
                        arguments: [
                            'campaign_id' => $draft->id,
                            'subject' => 'Executive Invitation: Upcoming Webinar',
                        ],
                        rawArguments: '{"campaign_id":'.$draft->id.',"subject":"Executive Invitation: Upcoming Webinar"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'Updated the draft subject.', finishReason: 'stop'),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'conversation_id' => $conv->id,
                'message' => 'Make the subject more professional.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('tool_executions.0.tool', 'update_campaign_draft')
            ->assertJsonPath('tool_executions.0.status', 'success')
            ->assertJsonPath('artifacts.0.data.subject', 'Executive Invitation: Upcoming Webinar');

        $draft->refresh();
        $this->assertSame('Executive Invitation: Upcoming Webinar', $draft->subject);
    }

    public function test_duplicate_client_message_id_returns_cached_response_without_reexecuting_tools(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $participantId = Participant::forBrand($admin->brand_id)->firstOrFail()->id;
        $conv = app(ConversationService::class)->create($admin->brand_id, $admin, 'Dedup Test');
        $initialCampaigns = Campaign::forBrand($admin->brand_id)->count();

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_once',
                        name: 'create_campaign_draft',
                        arguments: [
                            'name' => 'Single Draft',
                            'subject' => 'Hi',
                            'message' => 'Body',
                            'recipient_ids' => [$participantId],
                        ],
                        rawArguments: '{"name":"Single Draft","subject":"Hi","message":"Body","recipient_ids":['.$participantId.']}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'Draft created.', finishReason: 'stop'),
        ]);

        $first = $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'conversation_id' => $conv->id,
                'client_message_id' => 'client-abc-123',
                'message' => 'Create single draft',
            ])
            ->assertStatus(200);

        $second = $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'conversation_id' => $conv->id,
                'client_message_id' => 'client-abc-123',
                'message' => 'Create single draft',
            ])
            ->assertStatus(200);

        $this->assertSame($first->json('assistant_message_id'), $second->json('assistant_message_id'));
        $this->assertSame($initialCampaigns + 1, Campaign::forBrand($admin->brand_id)->count());
    }

    public function test_incomplete_tool_call_pairs_are_dropped_when_building_llm_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $conv = app(ConversationService::class)->create($admin->brand_id, $admin, 'Interrupted');

        $conv->messages()->create(['role' => 'user', 'content' => 'First question']);
        $conv->messages()->create([
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [['id' => 'orphan_call', 'type' => 'function', 'function' => ['name' => 'search_participants', 'arguments' => '{}']]],
        ]);
        // Simulate crash before tool result was persisted

        $history = app(ConversationService::class)->buildLlmHistory($conv);
        $this->assertCount(1, $history);
        $this->assertSame('user', $history[0]['role']);
    }
}
