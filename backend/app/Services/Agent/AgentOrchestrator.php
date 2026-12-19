<?php

namespace App\Services\Agent;

use App\Enums\AuditLogStatus;
use App\Models\User;
use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmToolCall;
use App\Services\Llm\SystemPromptBuilder;
use App\Services\TenantIntegrityValidator;
use Illuminate\Support\Str;

class AgentOrchestrator
{
    public function __construct(
        private readonly LlmClientInterface $llmClient,
        private readonly ToolRegistry $toolRegistry,
        private readonly SystemPromptBuilder $systemPromptBuilder,
        private readonly TenantIntegrityValidator $tenantIntegrityValidator,
    ) {
    }

    /**
     * @return array{
     *     request_id: string,
     *     status: string,
     *     message: string,
     *     tool_executions: array<int, array{tool: string, status: string, summary: string}>,
     *     artifacts: array<int, array{type: string, data: array<string, mixed>}>
     * }
     */
    public function handle(User $admin, int $brandId, string $brandName, string $userMessage, ?string $requestId = null): array
    {
        $this->tenantIntegrityValidator->assertAdminBelongsToBrand($brandId, $admin);

        $requestId ??= (string) Str::uuid();
        $context = new ToolExecutionContext($admin, $brandId, $brandName, $requestId);

        $maxIterations = max(1, (int) config('agent.max_iterations', 6));
        $maxToolCalls = max(1, (int) config('agent.max_tool_calls', 10));
        $maxToolBytes = max(1024, (int) config('agent.max_tool_result_bytes', 16384));
        $executionTimeout = max(10, (int) config('agent.execution_timeout_seconds', 60));

        $messages = [
            ['role' => 'system', 'content' => $this->systemPromptBuilder->build($brandName, $admin->name)],
            ['role' => 'user', 'content' => $userMessage],
        ];

        $toolExecutions = [];
        $artifacts = [];
        $totalToolCalls = 0;
        $hasSuccessfulWrite = false;
        $startedAt = microtime(true);

        for ($iteration = 1; $iteration <= $maxIterations; $iteration++) {
            if ((microtime(true) - $startedAt) >= $executionTimeout) {
                return $this->buildLimitOrFailureResponse(
                    requestId: $requestId,
                    hasSuccessfulWrite: $hasSuccessfulWrite,
                    toolExecutions: $toolExecutions,
                    artifacts: $artifacts,
                    fallbackMessage: 'The agent execution time limit was reached.',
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
                    return $this->buildLimitOrFailureResponse(
                        requestId: $requestId,
                        hasSuccessfulWrite: $hasSuccessfulWrite,
                        toolExecutions: $toolExecutions,
                        artifacts: $artifacts,
                        fallbackMessage: 'The AI provider encountered an error while generating the final response, but completed operations above were saved.',
                    );
                }

                throw $e;
            }

            if (! $response->hasToolCalls()) {
                $hasClarification = collect($artifacts)->contains(fn (array $a): bool => $a['type'] === 'clarification');

                return [
                    'request_id' => $requestId,
                    'status' => $hasClarification && ! $hasSuccessfulWrite ? 'clarification_required' : 'completed',
                    'message' => trim((string) ($response->content ?? '')) ?: 'Done.',
                    'tool_executions' => $toolExecutions,
                    'artifacts' => $artifacts,
                ];
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $response->content,
                'tool_calls' => array_map(fn (LlmToolCall $tc): array => [
                    'id' => $tc->id,
                    'type' => 'function',
                    'function' => [
                        'name' => $tc->name,
                        'arguments' => $tc->rawArguments,
                    ],
                ], $response->toolCalls),
            ];

            foreach ($response->toolCalls as $toolCall) {
                if ($totalToolCalls >= $maxToolCalls) {
                    return $this->buildLimitOrFailureResponse(
                        requestId: $requestId,
                        hasSuccessfulWrite: $hasSuccessfulWrite,
                        toolExecutions: $toolExecutions,
                        artifacts: $artifacts,
                        fallbackMessage: 'Maximum tool call limit reached for this request.',
                    );
                }

                $totalToolCalls++;

                $result = $this->toolRegistry->execute(
                    context: $context,
                    toolName: $toolCall->name,
                    rawArguments: $toolCall->arguments,
                    malformedArguments: $toolCall->malformedArguments,
                    argumentError: $toolCall->argumentError,
                );

                if ($result->toolName === 'create_campaign_draft' && $result->status === AuditLogStatus::Success) {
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

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCall->id,
                    'content' => $this->encodeToolResult($result->llmPayload, $maxToolBytes),
                ];
            }
        }

        return $this->buildLimitOrFailureResponse(
            requestId: $requestId,
            hasSuccessfulWrite: $hasSuccessfulWrite,
            toolExecutions: $toolExecutions,
            artifacts: $artifacts,
            fallbackMessage: 'Maximum agent reasoning iterations reached.',
        );
    }

    /**
     * @param  array<int, array{tool: string, status: string, summary: string}>  $toolExecutions
     * @param  array<int, array{type: string, data: array<string, mixed>}>  $artifacts
     * @return array{
     *     request_id: string,
     *     status: string,
     *     message: string,
     *     tool_executions: array<int, array{tool: string, status: string, summary: string}>,
     *     artifacts: array<int, array{type: string, data: array<string, mixed>}>
     * }
     */
    private function buildLimitOrFailureResponse(
        string $requestId,
        bool $hasSuccessfulWrite,
        array $toolExecutions,
        array $artifacts,
        string $fallbackMessage,
    ): array {
        return [
            'request_id' => $requestId,
            'status' => $hasSuccessfulWrite ? 'partial_success' : 'limit_reached',
            'message' => $fallbackMessage,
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
