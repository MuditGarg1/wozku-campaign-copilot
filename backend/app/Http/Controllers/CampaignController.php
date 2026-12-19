<?php

namespace App\Http\Controllers;

use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Campaign::class);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 50);

        $campaigns = Campaign::forBrand($this->tenantContext->brandId())
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return CampaignResource::collection($campaigns);
    }

    public function show(int $id): CampaignResource
    {
        $this->authorize('viewAny', Campaign::class);

        $campaign = Campaign::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('view', $campaign);

        return new CampaignResource($campaign);
    }
}
