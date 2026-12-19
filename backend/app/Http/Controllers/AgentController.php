<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgentMessageRequest;
use App\Models\Conversation;
use App\Services\Agent\AgentOrchestrator;
use App\Services\ConversationService;
use App\Services\Llm\LlmException;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AgentOrchestrator $agentOrchestrator,
        private readonly ConversationService $conversationService,
    ) {
    }

    public function chat(AgentMessageRequest $request): JsonResponse
    {
        $requestId = (string) Str::uuid();
        $validated = $request->validated();
        $message = trim((string) $validated['message']);
        $admin = $this->tenantContext->admin();
        $brandId = $this->tenantContext->brandId();

        $conversation = null;
        if (! empty($validated['conversation_id'])) {
            $conversation = $this->conversationService->findOwned(
                $brandId,
                $admin->id,
                (int) $validated['conversation_id'],
            );
            $this->authorize('view', $conversation);
        } else {
            $this->authorize('create', Conversation::class);
        }

        try {
            $result = $this->agentOrchestrator->handle(
                admin: $admin,
                brandId: $brandId,
                brandName: $this->tenantContext->brand()->name,
                userMessage: $message,
                requestId: $requestId,
                conversation: $conversation,
                clientMessageId: $validated['client_message_id'] ?? null,
            );

            $httpStatus = $result['status'] === 'conflict' ? 409 : 200;

            return response()->json($result, $httpStatus);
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
