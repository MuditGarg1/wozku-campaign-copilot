<?php

namespace App\Services\Agent;

use App\Enums\AuditLogStatus;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use App\Services\ConversationService;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmToolCall;
use App\Services\Llm\SystemPromptBuilder;
use App\Services\TenantIntegrityValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgentOrchestrator
{
    public function __construct(
        private readonly LlmClientInterface $llmClient,
        private readonly ToolRegistry $toolRegistry,
        private readonly SystemPromptBuilder $systemPromptBuilder,
        private readonly TenantIntegrityValidator $tenantIntegrityValidator,
        private readonly ConversationService $conversationService,
    ) {
    }

    /**
     * @return array{
     *     request_id: string,
     *     conversation_id: int,
     *     user_message_id: ?int,
     *     assistant_message_id: ?int,
     *     status: string,
     *     message: string,
     *     tool_executions: array<int, array{tool: string, status: string, summary: string}>,
     *     artifacts: array<int, array{type: string, data: array<string, mixed>}>
     * }
     */
    public function handle(
        User $admin,
        int $brandId,
        string $brandName,
        string $userMessage,
        ?string $requestId = null,
        ?Conversation $conversation = null,
        ?string $clientMessageId = null,
    ): array {
        $this->tenantIntegrityValidator->assertAdminBelongsToBrand($brandId, $admin);

        $requestId ??= (string) Str::uuid();
        $conversation ??= $this->conversationService->create(
            $brandId,
            $admin,
            $this->conversationService->generateTitle($userMessage),
        );

        // Idempotency check for duplicate client_message_id on this conversation
        if ($clientMessageId !== null && $clientMessageId !== '') {
            $existingUserMsg = ConversationMessage::where('conversation_id', $conversation->id)
                ->where('client_message_id', $clientMessageId)
                ->first();

            if ($existingUserMsg !== null) {
                $existingAssistant = ConversationMessage::where('conversation_id', $conversation->id)
                    ->where('id', '>', $existingUserMsg->id)
                    ->where('role', 'assistant')
                    ->whereNull('tool_calls')
                    ->orderBy('id')
                    ->first();

                $meta = $existingAssistant?->metadata ?? [];

                return [
                    'request_id' => $meta['request_id'] ?? $requestId,
                    'conversation_id' => $conversation->id,
                    'user_message_id' => $existingUserMsg->id,
                    'assistant_message_id' => $existingAssistant?->id,
                    'status' => $meta['status'] ?? 'completed',
                    'message' => $existingAssistant?->content ?? 'This message was already processed.',
                    'tool_executions' => $meta['tool_executions'] ?? [],
                    'artifacts' => $meta['artifacts'] ?? [],
                ];
            }
        }

        // Acquire per-conversation processing lock to prevent overlapping mutations
        $lockAcquired = DB::transaction(function () use ($conversation, $requestId): bool {
            $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->first();
            if (! $locked) {
                return false;
            }

            if (
                $locked->processing_request_id !== null
                && $locked->processing_started_at !== null
                && $locked->processing_started_at->gt(now()->subSeconds(90))
            ) {
                return false;
            }

            $locked->processing_request_id = $requestId;
            $locked->processing_started_at = now();
            $locked->save();

            return true;
        });

        if (! $lockAcquired) {
            return [
                'request_id' => $requestId,
                'conversation_id' => $conversation->id,
                'user_message_id' => null,
                'assistant_message_id' => null,
                'status' => 'conflict',
                'message' => 'Another request is currently processing in this conversation. Please wait a moment and try again.',
                'tool_executions' => [],
                'artifacts' => [],
            ];
        }

        try {
            $conversation->refresh();

            // Update default title on first user message
            if ($conversation->title === 'New conversation' && $conversation->messages()->count() === 0) {
                $conversation->title = $this->conversationService->generateTitle($userMessage);
                $conversation->save();
            }

            $persistedContext = is_array($conversation->context) ? $conversation->context : [];
            $context = new ToolExecutionContext(
                admin: $admin,
                brandId: $brandId,
                brandName: $brandName,
                requestId: $requestId,
                persistedContext: $persistedContext,
                conversationId: $conversation->id,
            );

            $history = $this->conversationService->buildLlmHistory($conversation);

            $userMsgRecord = $conversation->messages()->create([
                'role' => 'user',
                'content' => $userMessage,
                'client_message_id' => $clientMessageId ?: null,
            ]);

            $messages = array_merge(
                [['role' => 'system', 'content' => $this->systemPromptBuilder->build($brandName, $admin->name, $persistedContext)]],
                $history,
                [['role' => 'user', 'content' => $userMessage]],
            );

            $maxIterations = max(1, (int) config('agent.max_iterations', 6));
            $maxToolCalls = max(1, (int) config('agent.max_tool_calls', 10));
            $maxToolBytes = max(1024, (int) config('agent.max_tool_result_bytes', 16384));
            $executionTimeout = max(10, (int) config('agent.execution_timeout_seconds', 60));

            $toolExecutions = [];
            $artifacts = [];
            $totalToolCalls = 0;
            $hasSuccessfulWrite = false;
            $startedAt = microtime(true);

            for ($iteration = 1; $iteration <= $maxIterations; $iteration++) {
                if ((microtime(true) - $startedAt) >= $executionTimeout) {
                    return $this->finalizeAssistantResponse(
                        conversation: $conversation,
                        context: $context,
                        requestId: $requestId,
                        userMessageId: $userMsgRecord->id,
                        status: $hasSuccessfulWrite ? 'partial_success' : 'limit_reached',
                        content: 'The agent execution time limit was reached.',
                        toolExecutions: $toolExecutions,
                        artifacts: $artifacts,
                    );
                }

                try {
                    $response = $this->llmClient->chat(
                        messages: $messages,
                        tools: $this->toolRegistry->definitions(),
                        toolChoice: 'auto',
                    );
                } catch (LlmException $e) {
                    if ($hasSuccessfulWrite || $toolExecutions !== []) {
                        return $this->finalizeAssistantResponse(
                            conversation: $conversation,
                            context: $context,
                            requestId: $requestId,
                            userMessageId: $userMsgRecord->id,
                            status: $hasSuccessfulWrite ? 'partial_success' : 'limit_reached',
                            content: 'The AI provider encountered an error while generating the final response, but completed operations above were saved.',
                            toolExecutions: $toolExecutions,
                            artifacts: $artifacts,
                        );
                    }

                    throw $e;
                }

                if (! $response->hasToolCalls()) {
                    $hasClarification = collect($artifacts)->contains(fn (array $a): bool => $a['type'] === 'clarification');
                    $finalStatus = $hasClarification && ! $hasSuccessfulWrite ? 'clarification_required' : 'completed';
                    $finalContent = trim((string) ($response->content ?? '')) ?: 'Done.';

                    return $this->finalizeAssistantResponse(
                        conversation: $conversation,
                        context: $context,
                        requestId: $requestId,
                        userMessageId: $userMsgRecord->id,
                        status: $finalStatus,
                        content: $finalContent,
                        toolExecutions: $toolExecutions,
                        artifacts: $artifacts,
                    );
                }

                $rawToolCalls = array_map(fn (LlmToolCall $tc): array => [
                    'id' => $tc->id,
                    'type' => 'function',
                    'function' => [
                        'name' => $tc->name,
                        'arguments' => $tc->rawArguments,
                    ],
                ], $response->toolCalls);

                $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $response->content,
                    'tool_calls' => $rawToolCalls,
                ]);

                $messages[] = [
                    'role' => 'assistant',
                    'content' => $response->content,
                    'tool_calls' => $rawToolCalls,
                ];

                foreach ($response->toolCalls as $toolCall) {
                    if ($totalToolCalls >= $maxToolCalls) {
                        return $this->finalizeAssistantResponse(
                            conversation: $conversation,
                            context: $context,
                            requestId: $requestId,
                            userMessageId: $userMsgRecord->id,
                            status: $hasSuccessfulWrite ? 'partial_success' : 'limit_reached',
                            content: 'Maximum tool call limit reached for this request.',
                            toolExecutions: $toolExecutions,
                            artifacts: $artifacts,
                        );
                    }

                    $totalToolCalls++;

                    $result = $this->toolRegistry->execute(
                        context: $context,
                        toolName: $toolCall->name,
                        rawArguments: $toolCall->arguments,
                        malformedArguments: $toolCall->malformedArguments,
                        argumentError: $toolCall->argumentError,
                        toolCallId: $toolCall->id,
                    );

                    if (
                        in_array($result->toolName, ['create_campaign_draft', 'update_campaign_draft'], true)
                        && $result->status === AuditLogStatus::Success
                    ) {
                        $hasSuccessfulWrite = true;
                    }

                    $toolExecutions[] = [
                        'tool' => $result->toolName,
                        'status' => $result->status->value,
                        'summary' => $result->summary,
                    ];

                    if ($result->artifact !== null) {
                        $artifacts[] = $result->artifact;
                    }

                    $encodedToolContent = $this->encodeToolResult($result->llmPayload, $maxToolBytes);

                    $conversation->messages()->create([
                        'role' => 'tool',
                        'tool_call_id' => $toolCall->id,
                        'content' => $encodedToolContent,
                    ]);

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $toolCall->id,
                        'content' => $encodedToolContent,
                    ];
                }
            }

            return $this->finalizeAssistantResponse(
                conversation: $conversation,
                context: $context,
                requestId: $requestId,
                userMessageId: $userMsgRecord->id,
                status: $hasSuccessfulWrite ? 'partial_success' : 'limit_reached',
                content: 'Maximum agent reasoning iterations reached.',
                toolExecutions: $toolExecutions,
                artifacts: $artifacts,
            );
        } finally {
            Conversation::whereKey($conversation->id)->update([
                'processing_request_id' => null,
                'processing_started_at' => null,
            ]);
        }
    }

    /**
     * @param  array<int, array{tool: string, status: string, summary: string}>  $toolExecutions
     * @param  array<int, array{type: string, data: array<string, mixed>}>  $artifacts
     * @return array<string, mixed>
     */
    private function finalizeAssistantResponse(
        Conversation $conversation,
        ToolExecutionContext $context,
        string $requestId,
        int $userMessageId,
        string $status,
        string $content,
        array $toolExecutions,
        array $artifacts,
    ): array {
        $assistantMsg = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $content,
            'metadata' => [
                'request_id' => $requestId,
                'status' => $status,
                'tool_executions' => $toolExecutions,
                'artifacts' => $artifacts,
            ],
        ]);

        $conversation->context = $context->exportContext();
        $conversation->last_message_at = now();
        $conversation->save();

        return [
            'request_id' => $requestId,
            'conversation_id' => $conversation->id,
            'user_message_id' => $userMessageId,
            'assistant_message_id' => $assistantMsg->id,
            'status' => $status,
            'message' => $content,
            'tool_executions' => $toolExecutions,
            'artifacts' => $artifacts,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encodeToolResult(array $payload, int $maxBytes): string
    {
        $encoded = (string) json_encode($payload);
        if (strlen($encoded) <= $maxBytes) {
            return $encoded;
        }

        return (string) json_encode([
            'status' => $payload['status'] ?? 'ok',
            'truncated' => true,
            'message' => 'Tool result truncated to fit size limit.',
        ]);
    }
}
