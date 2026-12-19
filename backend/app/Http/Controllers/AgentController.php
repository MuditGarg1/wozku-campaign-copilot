<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgentMessageRequest;
use App\Services\Agent\AgentOrchestrator;
use App\Services\Llm\LlmException;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AgentOrchestrator $agentOrchestrator,
    ) {
    }

    public function chat(AgentMessageRequest $request): JsonResponse
    {
        $requestId = (string) Str::uuid();
        $message = trim((string) $request->validated('message'));

        try {
            $result = $this->agentOrchestrator->handle(
                admin: $this->tenantContext->admin(),
                brandId: $this->tenantContext->brandId(),
                brandName: $this->tenantContext->brand()->name,
                userMessage: $message,
                requestId: $requestId,
            );

            return response()->json($result);
        } catch (LlmException $e) {
            $status = match ($e->category) {
                'rate_limited' => 429,
                'timeout' => 504,
                'missing_configuration', 'authentication_error', 'permission_error', 'model_unavailable' => 503,
                default => 502,
            };

            return response()->json([
                'request_id' => $requestId,
                'code' => $e->category,
                'message' => $e->getMessage(),
            ], $status);
        }
    }
}
