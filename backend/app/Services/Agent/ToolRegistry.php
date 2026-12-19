<?php

namespace App\Services\Agent;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ToolRegistry
{
    private const FORBIDDEN_TENANT_KEYS = [
        'brand_id',
        'admin_id',
        'created_by',
        'approved_by',
        'approved_at',
        'bypass_approval',
    ];

    /** @var array<string, ToolInterface> */
    private array $tools = [];

    /**
     * @param  iterable<ToolInterface>  $tools
     */
    public function __construct(
        iterable $tools = [],
        private readonly ?AuditLogService $auditLogService = null,
    ) {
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
        ?string $toolCallId = null,
    ): ToolExecutionResult {
        $startedAt = microtime(true);
        $audit = $this->auditLogService ?? app(AuditLogService::class);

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
                sanitizedArguments: $rawArguments,
                sanitizedResult: ['code' => 'unknown_tool'],
                errorCode: 'unknown_tool',
            );
            $audit->recordSafely(
                brandId: $context->brandId,
                adminId: $context->admin->id,
                toolName: $result->toolName,
                status: $result->status,
                source: AuditActionSource::AiTool,
                arguments: $result->sanitizedArguments,
                result: $result->sanitizedResult,
                conversationId: $context->conversationId,
                requestId: $context->requestId,
                toolCallId: $toolCallId,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                errorCode: $result->errorCode,
            );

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
                errorCode: 'malformed_arguments',
            );
            $audit->recordSafely(
                brandId: $context->brandId,
                adminId: $context->admin->id,
                toolName: $toolName,
                status: $result->status,
                source: AuditActionSource::AiTool,
                arguments: $result->sanitizedArguments,
                result: $result->sanitizedResult,
                conversationId: $context->conversationId,
                requestId: $context->requestId,
                toolCallId: $toolCallId,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                errorCode: $result->errorCode,
            );

            return $result;
        }

        foreach (self::FORBIDDEN_TENANT_KEYS as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $rawArguments)) {
                $result = new ToolExecutionResult(
                    toolName: $toolName,
                    status: AuditLogStatus::Rejected,
                    summary: "Rejected unauthorized argument '{$forbiddenKey}' on '{$toolName}'.",
                    llmPayload: [
                        'status' => 'rejected',
                        'code' => 'unauthorized_argument',
                        'message' => "Argument '{$forbiddenKey}' is not allowed; tenant and approval context are server-controlled.",
                    ],
                    sanitizedArguments: $rawArguments,
                    sanitizedResult: ['code' => 'unauthorized_argument', 'field' => $forbiddenKey],
                    errorCode: 'unauthorized_argument',
                );
                $audit->recordSafely(
                    brandId: $context->brandId,
                    adminId: $context->admin->id,
                    toolName: $toolName,
                    status: $result->status,
                    source: AuditActionSource::AiTool,
                    arguments: $result->sanitizedArguments,
                    result: $result->sanitizedResult,
                    conversationId: $context->conversationId,
                    requestId: $context->requestId,
                    toolCallId: $toolCallId,
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    errorCode: $result->errorCode,
                );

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
                sanitizedArguments: $rawArguments,
                sanitizedResult: ['code' => 'validation_failed', 'errors' => $validator->errors()->toArray()],
                errorCode: 'validation_failed',
            );
            $audit->recordSafely(
                brandId: $context->brandId,
                adminId: $context->admin->id,
                toolName: $toolName,
                status: $result->status,
                source: AuditActionSource::AiTool,
                arguments: $result->sanitizedArguments,
                result: $result->sanitizedResult,
                conversationId: $context->conversationId,
                requestId: $context->requestId,
                toolCallId: $toolCallId,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                errorCode: $result->errorCode,
            );

            return $result;
        }

        $validated = $validator->validated();

        try {
            if ($tool->isWriteOperation()) {
                return DB::transaction(function () use ($tool, $context, $validated, $audit, $toolCallId, $startedAt): ToolExecutionResult {
                    $result = $tool->execute($context, $validated);
                    if (! $result->skipRegistryAudit) {
                        $audit->record(
                            brandId: $context->brandId,
                            adminId: $context->admin->id,
                            toolName: $result->toolName,
                            status: $result->status,
                            source: AuditActionSource::AiTool,
                            arguments: $result->sanitizedArguments,
                            result: $result->sanitizedResult,
                            conversationId: $context->conversationId,
                            campaignId: $result->campaignId ?? ($result->sanitizedResult['campaign_id'] ?? null),
                            requestId: $context->requestId,
                            toolCallId: $toolCallId,
                            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                            errorCode: $result->errorCode ?? ($result->sanitizedResult['code'] ?? null),
                        );
                    }

                    return $result;
                });
            }

            $result = $tool->execute($context, $validated);
            if (! $result->skipRegistryAudit) {
                $audit->recordSafely(
                    brandId: $context->brandId,
                    adminId: $context->admin->id,
                    toolName: $result->toolName,
                    status: $result->status,
                    source: AuditActionSource::AiTool,
                    arguments: $result->sanitizedArguments,
                    result: $result->sanitizedResult,
                    conversationId: $context->conversationId,
                    campaignId: $result->campaignId ?? ($result->sanitizedResult['campaign_id'] ?? null),
                    requestId: $context->requestId,
                    toolCallId: $toolCallId,
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    errorCode: $result->errorCode ?? ($result->sanitizedResult['code'] ?? null),
                );
            }

            return $result;
        } catch (AuthorizationException) {
            $result = new ToolExecutionResult(
                toolName: $toolName,
                status: AuditLogStatus::Rejected,
                summary: "Authorization denied for '{$toolName}'.",
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'unauthorized',
                    'message' => 'You are not authorized to perform this action.',
                ],
                sanitizedArguments: $validated,
                sanitizedResult: ['code' => 'unauthorized'],
                errorCode: 'unauthorized',
            );
            $audit->recordSafely(
                brandId: $context->brandId,
                adminId: $context->admin->id,
                toolName: $toolName,
                status: $result->status,
                source: AuditActionSource::AiTool,
                arguments: $result->sanitizedArguments,
                result: $result->sanitizedResult,
                conversationId: $context->conversationId,
                requestId: $context->requestId,
                toolCallId: $toolCallId,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                errorCode: $result->errorCode,
            );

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
                sanitizedArguments: $validated,
                sanitizedResult: ['code' => 'execution_failed'],
                errorCode: 'execution_failed',
            );
            $audit->recordSafely(
                brandId: $context->brandId,
                adminId: $context->admin->id,
                toolName: $toolName,
                status: $result->status,
                source: AuditActionSource::AiTool,
                arguments: $result->sanitizedArguments,
                result: $result->sanitizedResult,
                conversationId: $context->conversationId,
                requestId: $context->requestId,
                toolCallId: $toolCallId,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                errorCode: $result->errorCode,
            );

            return $result;
        }
    }
}
