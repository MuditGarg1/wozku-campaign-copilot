<?php

namespace App\Http\Controllers;

use App\Http\Requests\ParticipantSearchRequest;
use App\Http\Resources\ParticipantResource;
use App\Models\Participant;
use App\Services\ParticipantSearchService;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ParticipantController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ParticipantSearchService $participantSearchService,
    ) {
    }

    public function index(ParticipantSearchRequest $request): AnonymousResourceCollection|JsonResponse
    {
        $this->authorize('viewAny', Participant::class);

        $result = $this->participantSearchService->searchPaginated(
            $this->tenantContext->brandId(),
            $request->validated(),
        );

        if ($result['status'] === 'ambiguous_event') {
            return response()->json([
                'code' => $result['code'],
                'message' => $result['message'],
                'candidates' => $result['candidates'],
            ], 422);
        }

        if ($result['status'] === 'event_not_found') {
            return response()->json([
                'code' => $result['code'],
                'message' => $result['message'],
            ], 404);
        }

        if ($result['status'] === 'event_required') {
            return response()->json([
                'code' => $result['code'],
                'message' => $result['message'],
            ], 422);
        }

        return ParticipantResource::collection($result['paginator'])
            ->additional([
                'applied_filters' => $result['applied_filters'],
                'resolved_event' => $result['resolved_event'],
            ]);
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
