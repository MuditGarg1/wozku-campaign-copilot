<?php

namespace App\Services\Agent;

use App\Enums\AuditLogStatus;

readonly class ToolExecutionResult
{
    /**
     * @param  array<string, mixed>  $llmPayload
     * @param  ?array{type: string, data: array<string, mixed>}  $artifact
     * @param  array<string, mixed>  $sanitizedArguments
     * @param  array<string, mixed>  $sanitizedResult
     */
    public function __construct(
        public string $toolName,
        public AuditLogStatus $status,
        public string $summary,
        public array $llmPayload,
        public ?array $artifact = null,
        public array $sanitizedArguments = [],
        public array $sanitizedResult = [],
        public ?int $campaignId = null,
        public ?string $errorCode = null,
        public bool $skipRegistryAudit = false,
    ) {
    }
}
