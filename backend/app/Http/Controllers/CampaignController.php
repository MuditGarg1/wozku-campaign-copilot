<?php

namespace App\Http\Controllers;

use App\Enums\AuditActionSource;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Requests\UpdateCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Services\CampaignApprovalService;
use App\Services\CampaignDeliveryService;
use App\Services\CampaignService;
use App\Services\CampaignStatsService;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CampaignService $campaignService,
        private readonly CampaignStatsService $campaignStatsService,
        private readonly CampaignApprovalService $campaignApprovalService,
        private readonly CampaignDeliveryService $campaignDeliveryService,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Campaign::class);

        $request->validate([
            'status' => ['nullable', 'in:draft,approved,sent'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $campaigns = $this->campaignService->listCampaigns(
            brandId: $this->tenantContext->brandId(),
            status: $request->query('status'),
            perPage: (int) $request->integer('per_page', 15),
        );

        return CampaignResource::collection($campaigns);
    }

    public function show(int $id): CampaignResource|JsonResponse
    {
        $this->authorize('viewAny', Campaign::class);

        $result = $this->campaignService->getCampaignDetails($this->tenantContext->brandId(), $id);

        if ($result['status'] !== 'ok') {
            return response()->json([
                'code' => $result['code'],
                'message' => $result['message'],
            ], 404);
        }

        $this->authorize('view', $result['campaign']);

        return new CampaignResource($result['campaign']);
    }

    public function store(StoreCampaignRequest $request): JsonResponse
    {
        $this->authorize('create', Campaign::class);

        $result = $this->campaignService->createDraft(
            brandId: $this->tenantContext->brandId(),
            admin: $this->tenantContext->admin(),
            input: $request->validated(),
        );

        if ($result['status'] !== 'ok') {
            return response()->json(array_filter([
                'code' => $result['code'],
                'message' => $result['message'],
                'candidates' => $result['candidates'] ?? null,
            ]), 422);
        }

        return (new CampaignResource($result['campaign']))
            ->additional([
                'meta' => [
                    'approval_required' => true,
                    'recipient_count' => $result['recipient_count'],
                ],
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateCampaignRequest $request, int $id): CampaignResource|JsonResponse
    {
        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('update', $campaign);

        $result = $this->campaignService->updateDraft(
            brandId: $this->tenantContext->brandId(),
            campaignId: $campaign->id,
            input: $request->validated(),
        );

        if ($result['status'] !== 'ok') {
            $httpCode = $result['code'] === 'campaign_not_found' ? 404 : 422;

            return response()->json(array_filter([
                'code' => $result['code'],
                'message' => $result['message'],
                'candidates' => $result['candidates'] ?? null,
            ]), $httpCode);
        }

        return new CampaignResource($result['campaign']);
    }

    public function stats(int $id): JsonResponse
    {
        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('view', $campaign);

        $result = $this->campaignStatsService->getStats($this->tenantContext->brandId(), $campaign->id);

        return response()->json(['data' => $result['stats']]);
    }

    public function latestSentStats(): JsonResponse
    {
        $this->authorize('viewAny', Campaign::class);

        $result = $this->campaignStatsService->getLatestSentStats($this->tenantContext->brandId());

        if ($result['status'] !== 'ok') {
            return response()->json([
                'code' => $result['code'],
                'message' => $result['message'],
            ], 404);
        }

        return response()->json(['data' => $result['stats']]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('approve', $campaign);

        $validated = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $this->campaignApprovalService->approve(
            brandId: $this->tenantContext->brandId(),
            admin: $this->tenantContext->admin(),
            campaignId: $campaign->id,
            expectedRevision: (string) $validated['revision'],
            conversationId: isset($validated['conversation_id']) ? (int) $validated['conversation_id'] : null,
        );

        if ($result['status'] !== 'ok') {
            return response()->json(array_filter([
                'code' => $result['code'],
                'message' => $result['message'],
                'campaign' => $result['campaign'] ?? null,
            ]), $result['http_status']);
        }

        return response()->json([
            'message' => $result['message'],
            'data' => $result['campaign'],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('reject', $campaign);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:200'],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $this->campaignApprovalService->reject(
            brandId: $this->tenantContext->brandId(),
            admin: $this->tenantContext->admin(),
            campaignId: $campaign->id,
            reason: $validated['reason'] ?? null,
            conversationId: isset($validated['conversation_id']) ? (int) $validated['conversation_id'] : null,
        );

        if ($result['status'] !== 'ok') {
            return response()->json([
                'code' => $result['code'],
                'message' => $result['message'],
            ], $result['http_status']);
        }

        return response()->json([
            'message' => $result['message'],
            'data' => $result['campaign'],
        ]);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('send', $campaign);

        $validated = $request->validate([
            'conversation_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $this->campaignDeliveryService->queueDelivery(
            brandId: $this->tenantContext->brandId(),
            admin: $this->tenantContext->admin(),
            campaignId: $campaign->id,
            conversationId: isset($validated['conversation_id']) ? (int) $validated['conversation_id'] : null,
            source: AuditActionSource::AdministratorAction,
        );

        if ($result['status'] !== 'ok') {
            return response()->json(array_filter([
                'code' => $result['code'],
                'message' => $result['message'],
                'campaign' => $result['campaign'] ?? null,
                'delivery' => $result['delivery'] ?? null,
            ]), $result['http_status']);
        }

        return response()->json([
            'code' => $result['code'],
            'message' => $result['message'],
            'data' => $result['delivery'],
        ], $result['http_status']);
    }

    public function deliveryStatus(int $id): JsonResponse
    {
        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('view', $campaign);

        $result = $this->campaignDeliveryService->getDeliveryStatus(
            $this->tenantContext->brandId(),
            $campaign->id,
        );

        return response()->json([
            'data' => $result['delivery'],
        ]);
    }
}
