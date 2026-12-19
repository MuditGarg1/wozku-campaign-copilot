<?php

namespace App\Services\Agent;

use App\Enums\AuditLogStatus;
use App\Models\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ToolRegistry
{
    private const FORBIDDEN_TENANT_KEYS = ['brand_id', 'admin_id', 'created_by', 'approved_by'];

    /** @var array<string, ToolInterface> */
    private array $tools = [];

    /**
     * @param  iterable<ToolInterface>  $tools
     */
    public function __construct(iterable $tools = [])
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }
    }

    public function register(ToolInterface $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function definitions(): array
    {
        return array_values(array_map(fn (ToolInterface $tool): array => [
            'type' => 'function',
            'function' => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parametersSchema(),
            ],
        ], $this->tools));
    }

    /**
     * Validate, authorize, execute, and audit a tool call.
     *
     * @param  array<string, mixed>  $rawArguments
     */
    public function execute(
        ToolExecutionContext $context,
        string $toolName,
        array $rawArguments,
        bool $malformedArguments = false,
        ?string $argumentError = null,
    ): ToolExecutionResult {
        if (! isset($this->tools[$toolName])) {
            $result = new ToolExecutionResult(
                toolName: $toolName !== '' ? $toolName : 'unknown_tool',
                status: AuditLogStatus::Rejected,
                summary: "Rejected unknown tool '{$toolName}'.",
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'unknown_tool',
                    'message' => "Tool '{$toolName}' is not registered.",
                ],
                sanitizedArguments: $this->sanitizeForAudit($rawArguments),
                sanitizedResult: ['code' => 'unknown_tool'],
            );
            $this->recordAuditSafely($context, $result);

            return $result;
        }

        if ($malformedArguments) {
            $result = new ToolExecutionResult(
                toolName: $toolName,
                status: AuditLogStatus::Rejected,
                summary: "Rejected malformed arguments for '{$toolName}'.",
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'malformed_arguments',
                    'message' => $argumentError ?? 'Tool arguments must be valid JSON.',
                ],
                sanitizedArguments: ['_malformed' => true],
                sanitizedResult: ['code' => 'malformed_arguments'],
            );
            $this->recordAuditSafely($context, $result);

            return $result;
        }

        foreach (self::FORBIDDEN_TENANT_KEYS as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $rawArguments)) {
                $result = new ToolExecutionResult(
                    toolName: $toolName,
                    status: AuditLogStatus::Rejected,
                    summary: "Rejected unauthorized tenant/actor override '{$forbiddenKey}' on '{$toolName}'.",
                    llmPayload: [
                        'status' => 'rejected',
                        'code' => 'unauthorized_argument',
                        'message' => "Argument '{$forbiddenKey}' is not allowed; tenant context is server-controlled.",
                    ],
                    sanitizedArguments: $this->sanitizeForAudit($rawArguments),
                    sanitizedResult: ['code' => 'unauthorized_argument', 'field' => $forbiddenKey],
                );
                $this->recordAuditSafely($context, $result);

                return $result;
            }
        }

        $tool = $this->tools[$toolName];
        $validator = Validator::make($rawArguments, $tool->rules());

        if ($validator->fails()) {
            $result = new ToolExecutionResult(
                toolName: $toolName,
                status: AuditLogStatus::Rejected,
                summary: "Validation failed for '{$toolName}'.",
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'validation_failed',
                    'message' => 'Tool arguments failed validation.',
                    'errors' => $validator->errors()->toArray(),
                ],
                sanitizedArguments: $this->sanitizeForAudit($rawArguments),
                sanitizedResult: ['code' => 'validation_failed', 'errors' => $validator->errors()->toArray()],
            );
            $this->recordAuditSafely($context, $result);

            return $result;
        }

        $validated = $validator->validated();

        try {
            if ($tool->isWriteOperation()) {
                return DB::transaction(function () use ($tool, $context, $validated): ToolExecutionResult {
                    $result = $tool->execute($context, $validated);
                    $this->persistAudit($context, $result);

                    return $result;
                });
            }

            $result = $tool->execute($context, $validated);
            $this->recordAuditSafely($context, $result);

            return $result;
        } catch (AuthorizationException $e) {
            $result = new ToolExecutionResult(
                toolName: $toolName,
                status: AuditLogStatus::Rejected,
                summary: "Authorization denied for '{$toolName}'.",
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'unauthorized',
                    'message' => 'You are not authorized to perform this action.',
                ],
                sanitizedArguments: $this->sanitizeForAudit($validated),
                sanitizedResult: ['code' => 'unauthorized'],
            );
            $this->recordAuditSafely($context, $result);

            return $result;
        } catch (Throwable $e) {
            Log::error('Agent tool execution failed', [
                'request_id' => $context->requestId,
                'brand_id' => $context->brandId,
                'tool_name' => $toolName,
                'exception' => $e::class,
            ]);

            $result = new ToolExecutionResult(
                toolName: $toolName,
                status: AuditLogStatus::Failed,
                summary: "Execution failed for '{$toolName}'.",
                llmPayload: [
                    'status' => 'failed',
                    'code' => 'execution_failed',
                    'message' => 'The requested operation could not be completed.',
                ],
                sanitizedArguments: $this->sanitizeForAudit($validated),
                sanitizedResult: ['code' => 'execution_failed'],
            );
            $this->recordAuditSafely($context, $result);

            return $result;
        }
    }

    private function persistAudit(ToolExecutionContext $context, ToolExecutionResult $result): void
    {
        $log = new AuditLog([
            'tool_name' => $result->toolName,
            'arguments' => [
                'request_id' => $context->requestId,
                'input' => $result->sanitizedArguments,
            ],
            'result' => $result->sanitizedResult,
            'status' => $result->status,
        ]);
        $log->brand_id = $context->brandId;
        $log->admin_id = $context->admin->id;
        $log->save();
    }

    private function recordAuditSafely(ToolExecutionContext $context, ToolExecutionResult $result): void
    {
        try {
            $this->persistAudit($context, $result);
        } catch (Throwable $e) {
            Log::error('Failed to persist agent audit log', [
                'request_id' => $context->requestId,
                'brand_id' => $context->brandId,
                'tool_name' => $result->toolName,
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function sanitizeForAudit(array $arguments): array
    {
        $sanitized = $arguments;
        if (isset($sanitized['message']) && is_string($sanitized['message'])) {
            $sanitized['message'] = mb_substr($sanitized['message'], 0, 200);
        }

        return $sanitized;
    }
}
