<?php

namespace App\Services;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuditLogService
{
    private const MAX_PAYLOAD_BYTES = 8192;

    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'api_key',
        'groq_api_key',
        'authorization',
        'cookie',
        'set-cookie',
        'xsrf-token',
        'x-xsrf-token',
        'csrf',
        '_token',
        'secret',
        'token',
        'remember_token',
    ];

    /**
     * Persist an audit record synchronously (throws on failure so transactional writes roll back).
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $result
     */
    public function record(
        int $brandId,
        int $adminId,
        string $toolName,
        AuditLogStatus $status,
        AuditActionSource $source = AuditActionSource::AiTool,
        array $arguments = [],
        array $result = [],
        ?int $conversationId = null,
        ?int $campaignId = null,
        ?string $requestId = null,
        ?string $toolCallId = null,
        ?int $durationMs = null,
        ?string $errorCode = null,
    ): AuditLog {
        $log = new AuditLog([
            'tool_name' => mb_substr($toolName, 0, 120),
            'action_source' => $source,
            'arguments' => $this->boundAndSanitize($arguments),
            'result' => $this->boundAndSanitize($result),
            'status' => $status,
            'duration_ms' => $durationMs,
            'error_code' => $errorCode ? mb_substr($errorCode, 0, 80) : null,
        ]);

        $log->brand_id = $brandId;
        $log->admin_id = $adminId;
        $log->conversation_id = $conversationId;
        $log->campaign_id = $campaignId;
        $log->request_id = $requestId ? mb_substr($requestId, 0, 64) : null;
        $log->tool_call_id = $toolCallId ? mb_substr($toolCallId, 0, 100) : null;
        $log->save();

        return $log;
    }

    /**
     * Best-effort audit persistence for rejected/failed read operations outside write transactions.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $result
     */
    public function recordSafely(
        int $brandId,
        int $adminId,
        string $toolName,
        AuditLogStatus $status,
        AuditActionSource $source = AuditActionSource::AiTool,
        array $arguments = [],
        array $result = [],
        ?int $conversationId = null,
        ?int $campaignId = null,
        ?string $requestId = null,
        ?string $toolCallId = null,
        ?int $durationMs = null,
        ?string $errorCode = null,
    ): ?AuditLog {
        try {
            return $this->record(
                brandId: $brandId,
                adminId: $adminId,
                toolName: $toolName,
                status: $status,
                source: $source,
                arguments: $arguments,
                result: $result,
                conversationId: $conversationId,
                campaignId: $campaignId,
                requestId: $requestId,
                toolCallId: $toolCallId,
                durationMs: $durationMs,
                errorCode: $errorCode,
            );
        } catch (Throwable $e) {
            Log::error('Failed to persist audit log', [
                'brand_id' => $brandId,
                'tool_name' => $toolName,
                'request_id' => $requestId,
                'exception' => $e::class,
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForBrand(int $brandId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = AuditLog::forBrand($brandId)
            ->with(['administrator:id,name,email'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['tool_name'])) {
            $query->where('tool_name', (string) $filters['tool_name']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['action_source'])) {
            $query->where('action_source', (string) $filters['action_source']);
        }

        if (! empty($filters['campaign_id'])) {
            $query->where('campaign_id', (int) $filters['campaign_id']);
        }

        if (! empty($filters['conversation_id'])) {
            $query->where('conversation_id', (int) $filters['conversation_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        return $query->paginate(min(max($perPage, 1), 50));
    }

    public function findForBrand(int $brandId, int $id): AuditLog
    {
        return AuditLog::forBrand($brandId)
            ->with(['administrator:id,name,email'])
            ->whereKey($id)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function boundAndSanitize(array $payload): array
    {
        $sanitized = $this->sanitizeRecursive($payload);
        $encoded = (string) json_encode($sanitized);

        if (strlen($encoded) <= self::MAX_PAYLOAD_BYTES) {
            return $sanitized;
        }

        return [
            '_truncated' => true,
            '_original_bytes' => strlen($encoded),
            'summary' => mb_substr($encoded, 0, 500),
        ];
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sanitizeRecursive(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $keyLower = is_string($key) ? strtolower($key) : '';

            if ($keyLower !== '' && $this->isSensitiveKey($keyLower)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizeRecursive($value);
            } elseif (is_string($value)) {
                $trimmed = $this->redactInlineSecrets($value);
                $clean[$key] = mb_strlen($trimmed) > 300
                    ? mb_substr($trimmed, 0, 300).'...'
                    : $trimmed;
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::REDACTED_KEYS as $sensitive) {
            if ($key === $sensitive || str_contains($key, $sensitive)) {
                return true;
            }
        }

        return false;
    }

    private function redactInlineSecrets(string $value): string
    {
        return (string) preg_replace('/\b(gsk_[A-Za-z0-9_-]{8,}|Bearer\s+[A-Za-z0-9._-]+)\b/i', '[REDACTED]', $value);
    }
}
