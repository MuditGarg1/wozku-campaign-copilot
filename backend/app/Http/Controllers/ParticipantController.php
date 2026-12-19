<?php

namespace App\Http\Controllers;

use App\Http\Resources\ParticipantResource;
use App\Models\Participant;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ParticipantController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Participant::class);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 50);

        $participants = Participant::forBrand($this->tenantContext->brandId())
            ->orderBy('id')
            ->paginate($perPage);

        return ParticipantResource::collection($participants);
    }

    public function show(int $id): ParticipantResource
    {
        $this->authorize('viewAny', Participant::class);

        $participant = Participant::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('view', $participant);

        return new ParticipantResource($participant);
    }
}
