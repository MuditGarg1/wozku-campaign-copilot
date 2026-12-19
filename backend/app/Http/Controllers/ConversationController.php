<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Conversation;
use App\Services\CampaignApprovalService;
use App\Services\ConversationService;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ConversationService $conversationService,
        private readonly CampaignApprovalService $campaignApprovalService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $perPage = min(max((int) $request->integer('per_page', 20), 1), 50);
        $paginator = $this->conversationService->listForAdmin(
            $this->tenantContext->brandId(),
            $this->tenantContext->admin()->id,
            $perPage,
        );

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Conversation $c): array => [
                'id' => $c->id,
                'title' => $c->title,
                'last_message_at' => $c->last_message_at?->toISOString(),
                'created_at' => $c->created_at?->toISOString(),
                'updated_at' => $c->updated_at?->toISOString(),
            ])->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Conversation::class);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
        ]);

        $conversation = $this->conversationService->create(
            $this->tenantContext->brandId(),
            $this->tenantContext->admin(),
            $validated['title'] ?? null,
        );

        return response()->json([
            'data' => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'last_message_at' => $conversation->last_message_at?->toISOString(),
                'created_at' => $conversation->created_at?->toISOString(),
            ],
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $brandId = $this->tenantContext->brandId();
        $conversation = $this->conversationService->findOwned(
            $brandId,
            $this->tenantContext->admin()->id,
            $id,
        );

        $this->authorize('view', $conversation);

        $messages = $this->conversationService->getVisibleMessages($conversation);

        // Synchronize campaign_draft artifacts with authoritative database status
        $messages = array_map(function (array $msg) use ($brandId): array {
            if (empty($msg['artifacts'])) {
                return $msg;
            }

            $msg['artifacts'] = array_map(function (array $artifact) use ($brandId): array {
                if (($artifact['type'] ?? '') !== 'campaign_draft' || empty($artifact['data']['campaign_id'])) {
                    return $artifact;
                }

                $campaign = Campaign::forBrand($brandId)
                    ->whereKey((int) $artifact['data']['campaign_id'])
                    ->first();

                if (! $campaign) {
                    $artifact['data']['status'] = 'deleted';
                    $artifact['data']['approval_required'] = false;

                    return $artifact;
                }

                $authoritative = $this->campaignApprovalService->buildPreviewPayload($campaign);
                $artifact['data'] = [
                    ...$artifact['data'],
                    ...$authoritative,
                ];

                return $artifact;
            }, $msg['artifacts']);

            return $msg;
        }, $messages);

        return response()->json([
            'data' => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'last_message_at' => $conversation->last_message_at?->toISOString(),
                'messages' => $messages,
            ],
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $conversation = $this->conversationService->findOwned(
            $this->tenantContext->brandId(),
            $this->tenantContext->admin()->id,
            $id,
        );

        $this->authorize('delete', $conversation);

        $this->conversationService->delete($conversation);

        return response()->json([
            'message' => 'Conversation deleted.',
        ]);
    }
}
