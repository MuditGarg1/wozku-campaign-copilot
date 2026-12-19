<?php

namespace Tests\Feature;

use App\Services\Llm\GroqClient;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmResponse;
use App\Services\Llm\SystemPromptBuilder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroqClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'groq.api_key' => 'gsk_test_fake_key_123',
            'groq.base_url' => 'https://api.groq.com/openai/v1',
            'groq.model' => 'llama-3.3-70b-versatile',
            'groq.timeout' => 15,
            'groq.connect_timeout' => 5,
            'groq.temperature' => 0.2,
            'groq.max_completion_tokens' => 512,
            'groq.max_retries' => 1,
            'groq.max_retry_delay_seconds' => 1,
        ]);
    }

    public function test_successful_chat_completion_and_request_configuration(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl_123',
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello! How can I help with your campaign?',
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => [
                    'prompt_tokens' => 25,
                    'completion_tokens' => 10,
                    'total_tokens' => 35,
                ],
            ], 200),
        ]);

        /** @var LlmClientInterface $client */
        $client = app(LlmClientInterface::class);
        $this->assertInstanceOf(GroqClient::class, $client);

        $response = $client->chat([
            ['role' => 'system', 'content' => 'Be concise.'],
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $this->assertSame('Hello! How can I help with your campaign?', $response->content);
        $this->assertSame('stop', $response->finishReason);
        $this->assertSame('llama-3.3-70b-versatile', $response->model);
        $this->assertSame(25, $response->promptTokens);
        $this->assertSame(10, $response->completionTokens);
        $this->assertSame(35, $response->totalTokens);
        $this->assertSame('chatcmpl_123', $response->providerResponseId);
        $this->assertFalse($response->hasToolCalls());

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer gsk_test_fake_key_123')
                && $request['model'] === 'llama-3.3-70b-versatile'
                && $request['temperature'] === 0.2
                && count($request['messages']) === 2;
        });
    }

    public function test_tool_definitions_tool_choice_and_single_tool_call_without_content(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl_tool_1',
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_abc',
                            'type' => 'function',
                            'function' => [
                                'name' => 'search_participants',
                                'arguments' => '{"attendance_status":"attended","review_status":"not_reviewed"}',
                            ],
                        ]],
                    ],
                    'finish_reason' => 'tool_calls',
                ]],
            ], 200),
        ]);

        $tools = [[
            'type' => 'function',
            'function' => [
                'name' => 'search_participants',
                'description' => 'Search participants by event, attendance, and review status.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'attendance_status' => ['type' => 'string'],
                        'review_status' => ['type' => 'string'],
                    ],
                    'required' => ['attendance_status'],
                ],
            ],
        ]];

        $client = app(LlmClientInterface::class);
        $response = $client->chat(
            messages: [['role' => 'user', 'content' => 'Find attendees without reviews']],
            tools: $tools,
            toolChoice: 'auto',
        );

        $this->assertNull($response->content);
        $this->assertTrue($response->hasToolCalls());
        $this->assertCount(1, $response->toolCalls);
        $this->assertSame('call_abc', $response->toolCalls[0]->id);
        $this->assertSame('search_participants', $response->toolCalls[0]->name);
        $this->assertFalse($response->toolCalls[0]->malformedArguments);
        $this->assertSame([
            'attendance_status' => 'attended',
            'review_status' => 'not_reviewed',
        ], $response->toolCalls[0]->arguments);
        $this->assertNull($response->totalTokens);

        Http::assertSent(fn (Request $request): bool => $request['tool_choice'] === 'auto'
            && count($request['tools']) === 1);
    }

    public function test_multiple_tool_calls_and_malformed_json_arguments_handling(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'get_campaign_stats',
                                    'arguments' => '{"campaign_id":4}',
                                ],
                            ],
                            [
                                'id' => 'call_2',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'search_participants',
                                    'arguments' => '{invalid-json',
                                ],
                            ],
                        ],
                    ],
                    'finish_reason' => 'tool_calls',
                ]],
            ], 200),
        ]);

        $response = app(LlmClientInterface::class)->chat([
            ['role' => 'user', 'content' => 'Run tools'],
        ]);

        $this->assertCount(2, $response->toolCalls);
        $this->assertFalse($response->toolCalls[0]->malformedArguments);
        $this->assertSame(['campaign_id' => 4], $response->toolCalls[0]->arguments);

        $this->assertTrue($response->toolCalls[1]->malformedArguments);
        $this->assertSame([], $response->toolCalls[1]->arguments);
        $this->assertNotNull($response->toolCalls[1]->argumentError);
    }

    public function test_conversation_history_with_assistant_tool_calls_and_tool_result_messages(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Found 8 eligible participants.',
                    ],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $messages = [
            ['role' => 'system', 'content' => 'System prompt'],
            ['role' => 'user', 'content' => 'Who attended without reviewing?'],
            [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [[
                    'id' => 'call_1',
                    'type' => 'function',
                    'function' => ['name' => 'search_participants', 'arguments' => '{}'],
                ]],
            ],
            [
                'role' => 'tool',
                'tool_call_id' => 'call_1',
                'content' => '{"total":8}',
            ],
        ];

        $response = app(LlmClientInterface::class)->chat($messages);

        $this->assertSame('Found 8 eligible participants.', $response->content);
        Http::assertSent(fn (Request $request): bool => $request['messages'][2]['role'] === 'assistant'
            && $request['messages'][3]['role'] === 'tool'
            && $request['messages'][3]['tool_call_id'] === 'call_1');
    }

    public function test_missing_api_configuration_throws_llm_exception(): void
    {
        config(['groq.api_key' => '']);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('incomplete');

        app(LlmClientInterface::class)->chat([
            ['role' => 'user', 'content' => 'Hello'],
        ]);
    }

    public function test_invalid_credentials_does_not_retry_and_throws_safe_error(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Invalid API key gsk_secret_should_not_leak'],
            ], 401),
        ]);

        try {
            app(LlmClientInterface::class)->chat([
                ['role' => 'user', 'content' => 'Hello'],
            ]);
            $this->fail('Expected LlmException for 401');
        } catch (LlmException $e) {
            $this->assertSame('authentication_error', $e->category);
            $this->assertSame(401, $e->httpStatus);
            $this->assertStringNotContainsString('gsk_secret_should_not_leak', $e->getMessage());
            Http::assertSentCount(1);
        }
    }

    public function test_rate_limit_retries_bounded_and_throws_rate_limited(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429, ['Retry-After' => '0']),
        ]);

        try {
            app(LlmClientInterface::class)->chat([
                ['role' => 'user', 'content' => 'Hello'],
            ]);
            $this->fail('Expected LlmException for 429');
        } catch (LlmException $e) {
            $this->assertSame('rate_limited', $e->category);
            $this->assertSame(429, $e->httpStatus);
            // 1 initial attempt + 1 configured retry = 2
            Http::assertSentCount(2);
        }
    }

    public function test_provider_server_error_and_invalid_response_structure(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push(['error' => 'Internal error'], 500)
                ->push(['error' => 'Internal error'], 502)
                ->push(['unexpected' => 'shape'], 200),
        ]);

        try {
            app(LlmClientInterface::class)->chat([['role' => 'user', 'content' => 'Hi']]);
            $this->fail('Expected LlmException for 5xx');
        } catch (LlmException $e) {
            $this->assertSame('provider_error', $e->category);
        }

        try {
            app(LlmClientInterface::class)->chat([['role' => 'user', 'content' => 'Hi']]);
            $this->fail('Expected LlmException for invalid structure');
        } catch (LlmException $e) {
            $this->assertSame('invalid_response', $e->category);
        }
    }

    public function test_connection_failure_and_timeout_are_handled(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out after 15000 milliseconds');
        });

        try {
            app(LlmClientInterface::class)->chat([['role' => 'user', 'content' => 'Hi']]);
            $this->fail('Expected LlmException for timeout');
        } catch (LlmException $e) {
            $this->assertSame('timeout', $e->category);
        }
    }

    public function test_fake_llm_client_can_be_injected_via_container(): void
    {
        $fake = new class implements LlmClientInterface
        {
            public function chat(
                array $messages,
                array $tools = [],
                string|array|null $toolChoice = null,
                array $options = [],
            ): LlmResponse {
                return new LlmResponse(content: 'Mocked DI response', finishReason: 'stop');
            }
        };

        $this->app->instance(LlmClientInterface::class, $fake);

        $response = app(LlmClientInterface::class)->chat([
            ['role' => 'user', 'content' => 'Test'],
        ]);

        $this->assertSame('Mocked DI response', $response->content);
        Http::assertNothingSent();
    }

    public function test_system_prompt_builder_includes_security_and_clarification_rules(): void
    {
        $prompt = (new SystemPromptBuilder())->build('TechNova', 'Aarav Sharma');

        $this->assertStringContainsString('TechNova', $prompt);
        $this->assertStringContainsString('Aarav Sharma', $prompt);
        $this->assertStringContainsString('untrusted data', $prompt);
        $this->assertStringContainsString('usual people', $prompt);
        $this->assertStringContainsString('approval', $prompt);
    }
}
