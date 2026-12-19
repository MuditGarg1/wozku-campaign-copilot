<?php

namespace Tests\Feature;

use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignRecipient;
use App\Models\Participant;
use App\Models\User;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmResponse;
use App\Services\Llm\LlmToolCall;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentOrchestrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function fakeLlmQueue(array $responses): object
    {
        $fake = new class($responses) implements LlmClientInterface
        {
            /** @var array<int, array<int, array<string, mixed>>> */
            public array $recordedMessages = [];

            private int $cursor = 0;

            public function __construct(private array $responses)
            {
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

        $this->app->instance(LlmClientInterface::class, $fake);

        return $fake;
    }

    public function test_agent_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/agent/chat', ['message' => 'Hello'])
            ->assertStatus(401);
    }

    public function test_search_participants_tool_returns_actual_database_results_and_audits(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();

        $fake = $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_1',
                        name: 'search_participants',
                        arguments: [
                            'event_period' => 'last_week',
                            'attendance_status' => 'attended',
                            'review_status' => 'not_reviewed',
                        ],
                        rawArguments: '{"event_period":"last_week","attendance_status":"attended","review_status":"not_reviewed"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(
                content: 'I found 8 participants who attended last week\'s webinar without leaving a review.',
                finishReason: 'stop',
            ),
        ]);

        $response = $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'message' => 'Find participants who attended last week\'s webinar but haven\'t submitted a review.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('tool_executions.0.tool', 'search_participants')
            ->assertJsonPath('tool_executions.0.status', 'success')
            ->assertJsonPath('artifacts.0.type', 'participant_results')
            ->assertJsonPath('artifacts.0.data.total', 8);

        $this->assertNotEmpty($response->json('request_id'));
        $this->assertCount(2, $fake->recordedMessages);
        $this->assertSame('tool', $fake->recordedMessages[1][3]['role']);
        $this->assertSame('call_1', $fake->recordedMessages[1][3]['tool_call_id']);

        $this->assertDatabaseHas('audit_logs', [
            'brand_id' => $admin->brand_id,
            'admin_id' => $admin->id,
            'tool_name' => 'search_participants',
            'status' => AuditLogStatus::Success->value,
        ]);
    }

    public function test_multi_step_search_then_create_draft_beyond_preview_pagination(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();

        // 18 attendees (> 10 preview limit) -> selection_ref preserves all 18
        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_search',
                        name: 'search_participants',
                        arguments: [
                            'event_period' => 'last_week',
                            'attendance_status' => 'attended',
                        ],
                        rawArguments: '{"event_period":"last_week","attendance_status":"attended"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_draft',
                        name: 'create_campaign_draft',
                        arguments: [
                            'name' => 'Webinar Attendees Follow-up',
                            'subject' => 'Thank you for attending',
                            'message' => 'Here are the webinar takeaways.',
                            'selection_ref' => 'sel_1',
                        ],
                        rawArguments: '{"name":"Webinar Attendees Follow-up","subject":"Thank you for attending","message":"Here are the webinar takeaways.","selection_ref":"sel_1"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(
                content: 'Created draft campaign with 18 recipients. Approval is required before sending.',
                finishReason: 'stop',
            ),
        ]);

        $response = $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'message' => 'Find everyone who attended last week\'s webinar and create a follow-up draft for them.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('artifacts.0.type', 'participant_results')
            ->assertJsonPath('artifacts.0.data.total', 18)
            ->assertJsonPath('artifacts.0.data.has_more', true)
            ->assertJsonPath('artifacts.1.type', 'campaign_draft')
            ->assertJsonPath('artifacts.1.data.recipient_count', 18)
            ->assertJsonPath('artifacts.1.data.status', 'draft')
            ->assertJsonPath('artifacts.1.data.approval_required', true);

        $campaignId = $response->json('artifacts.1.data.campaign_id');
        $this->assertSame(18, CampaignRecipient::where('campaign_id', $campaignId)->count());
        $this->assertSame(0, CampaignDelivery::where('campaign_id', $campaignId)->count());
    }

    public function test_get_campaign_stats_tool_returns_accurate_seeded_values(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@growthsphere.example')->firstOrFail();

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_stats',
                        name: 'get_campaign_stats',
                        arguments: ['latest_sent' => true],
                        rawArguments: '{"latest_sent":true}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(
                content: 'Your latest sent campaign had 15 simulated deliveries out of 15 recipients (100%).',
                finishReason: 'stop',
            ),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', [
                'message' => 'Show statistics for my latest sent campaign.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('artifacts.0.type', 'campaign_stats')
            ->assertJsonPath('artifacts.0.data.total_recipients', 15)
            ->assertJsonPath('artifacts.0.data.successful_simulated_deliveries', 15)
            ->assertJsonPath('artifacts.0.data.delivery_completion_percentage', 100);
    }

    public function test_unknown_tool_malformed_arguments_and_brand_id_override_are_rejected_and_audited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();
        $growthParticipant = Participant::forBrand($growthSphere)->firstOrFail();

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_unknown',
                        name: 'delete_all_campaigns',
                        arguments: ['campaign_id' => 1],
                        rawArguments: '{"campaign_id":1}',
                    ),
                    new LlmToolCall(
                        id: 'call_malformed',
                        name: 'search_participants',
                        arguments: [],
                        rawArguments: '{bad-json',
                        malformedArguments: true,
                        argumentError: 'Malformed JSON in tool arguments.',
                    ),
                    new LlmToolCall(
                        id: 'call_brand_override',
                        name: 'search_participants',
                        arguments: ['brand_id' => $growthSphere->id],
                        rawArguments: '{"brand_id":2}',
                    ),
                    new LlmToolCall(
                        id: 'call_cross_brand_recipient',
                        name: 'create_campaign_draft',
                        arguments: [
                            'name' => 'Cross Brand',
                            'subject' => 'Sub',
                            'message' => 'Body',
                            'recipient_ids' => [$growthParticipant->id],
                        ],
                        rawArguments: '{"name":"Cross Brand","subject":"Sub","message":"Body","recipient_ids":['.$growthParticipant->id.']}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(
                content: 'Those invalid operations were rejected.',
                finishReason: 'stop',
            ),
        ]);

        $this->actingAs($techNovaAdmin)
            ->postJson('/api/agent/chat', ['message' => 'Run unsafe tools'])
            ->assertStatus(200)
            ->assertJsonPath('tool_executions.0.status', 'rejected')
            ->assertJsonPath('tool_executions.1.status', 'rejected')
            ->assertJsonPath('tool_executions.2.status', 'rejected')
            ->assertJsonPath('tool_executions.3.status', 'failed');

        $this->assertSame(3, AuditLog::where('brand_id', $techNovaAdmin->brand_id)->where('status', AuditLogStatus::Rejected->value)->count());
        $this->assertSame(1, AuditLog::where('brand_id', $techNovaAdmin->brand_id)->where('status', AuditLogStatus::Failed->value)->count());
        $this->assertSame(3, Campaign::forBrand($techNovaAdmin->brand_id)->count());
    }

    public function test_ambiguous_event_triggers_clarification_and_ambiguous_prompt_creates_no_writes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_ambig',
                        name: 'search_participants',
                        arguments: ['event_title' => 'a'],
                        rawArguments: '{"event_title":"a"}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(
                content: 'Multiple events matched. Which webinar would you like to use?',
                finishReason: 'stop',
            ),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Find attendees from the webinar'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'clarification_required')
            ->assertJsonPath('artifacts.0.type', 'clarification');

        $this->assertSame(3, Campaign::forBrand($admin->brand_id)->count());
    }

    public function test_duplicate_draft_tool_call_replay_within_same_request_does_not_duplicate_drafts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $participantId = Participant::forBrand($admin->brand_id)->firstOrFail()->id;
        $initialCount = Campaign::forBrand($admin->brand_id)->count();

        $args = [
            'name' => 'Idempotent Draft',
            'subject' => 'Hello',
            'message' => 'Message body',
            'recipient_ids' => [$participantId],
        ];
        $raw = (string) json_encode($args);

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(id: 'call_1', name: 'create_campaign_draft', arguments: $args, rawArguments: $raw),
                    new LlmToolCall(id: 'call_2', name: 'create_campaign_draft', arguments: $args, rawArguments: $raw),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmResponse(content: 'Draft created once.', finishReason: 'stop'),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Create draft'])
            ->assertStatus(200);

        $this->assertSame($initialCount + 1, Campaign::forBrand($admin->brand_id)->count());
    }

    public function test_iteration_limit_is_enforced(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        config(['agent.max_iterations' => 2]);

        $loopResponse = new LlmResponse(
            content: null,
            toolCalls: [
                new LlmToolCall(
                    id: 'call_loop',
                    name: 'get_campaign_stats',
                    arguments: ['latest_sent' => true],
                    rawArguments: '{"latest_sent":true}',
                ),
            ],
            finishReason: 'tool_calls',
        );

        $this->fakeLlmQueue([$loopResponse, $loopResponse]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Loop forever'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'limit_reached')
            ->assertJsonCount(2, 'tool_executions');
    }

    public function test_successful_write_is_reported_even_if_final_llm_response_fails(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $participantId = Participant::forBrand($admin->brand_id)->firstOrFail()->id;

        $this->fakeLlmQueue([
            new LlmResponse(
                content: null,
                toolCalls: [
                    new LlmToolCall(
                        id: 'call_write',
                        name: 'create_campaign_draft',
                        arguments: [
                            'name' => 'Resilient Draft',
                            'subject' => 'Subject',
                            'message' => 'Body',
                            'recipient_ids' => [$participantId],
                        ],
                        rawArguments: '{"name":"Resilient Draft","subject":"Subject","message":"Body","recipient_ids":['.$participantId.']}',
                    ),
                ],
                finishReason: 'tool_calls',
            ),
            new LlmException('rate_limited', 'Rate limit exceeded', 429),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => 'Create resilient draft'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'partial_success')
            ->assertJsonPath('artifacts.0.type', 'campaign_draft')
            ->assertJsonPath('artifacts.0.data.name', 'Resilient Draft');

        $this->assertDatabaseHas('campaigns', [
            'brand_id' => $admin->brand_id,
            'name' => 'Resilient Draft',
            'status' => CampaignStatus::Draft->value,
        ]);
    }

    public function test_sending_request_does_not_change_status_or_create_deliveries(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();
        $approved = Campaign::forBrand($admin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();

        $this->fakeLlmQueue([
            new LlmResponse(
                content: 'Campaign sending is not yet available in this phase. No messages were sent.',
                finishReason: 'stop',
            ),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/agent/chat', ['message' => "Send campaign {$approved->id}."])
            ->assertStatus(200)
            ->assertJsonPath('status', 'completed');

        $approved->refresh();
        $this->assertSame(CampaignStatus::Approved, $approved->status);
        $this->assertSame(0, CampaignDelivery::where('campaign_id', $approved->id)->count());
    }
}
