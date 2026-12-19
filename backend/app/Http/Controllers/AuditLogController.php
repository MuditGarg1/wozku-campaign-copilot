<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogService $auditLogService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AuditLog::class);

        $validated = $request->validate([
            'tool_name' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:success,failed,rejected'],
            'action_source' => ['nullable', 'in:ai_tool,administrator_action,background_queue'],
            'campaign_id' => ['nullable', 'integer', 'min:1'],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $this->auditLogService->listForBrand(
            brandId: $this->tenantContext->brandId(),
            filters: $validated,
            perPage: (int) ($validated['per_page'] ?? 20),
        );

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (AuditLog $log): array => $this->transform($log))->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $log = $this->auditLogService->findForBrand($this->tenantContext->brandId(), $id);
        $this->authorize('view', $log);

        return response()->json([
            'data' => $this->transform($log),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(AuditLog $log): array
    {
        return [
            'id' => $log->id,
            'tool_name' => $log->tool_name,
            'action_source' => $log->action_source?->value ?? (string) $log->action_source,
            'status' => $log->status?->value ?? (string) $log->status,
            'duration_ms' => $log->duration_ms,
            'error_code' => $log->error_code,
            'campaign_id' => $log->campaign_id,
            'conversation_id' => $log->conversation_id,
            'request_id' => $log->request_id,
            'tool_call_id' => $log->tool_call_id,
            'administrator' => $log->administrator ? [
                'id' => $log->administrator->id,
                'name' => $log->administrator->name,
                'email' => $log->administrator->email,
            ] : null,
            'arguments' => $log->arguments,
            'result' => $log->result,
            'created_at' => $log->created_at?->toISOString(),
        ];
    }
}
