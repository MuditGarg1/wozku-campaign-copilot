<?php

namespace App\Http\Controllers;

use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Support\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Event::class);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 50);

        $events = Event::forBrand($this->tenantContext->brandId())
            ->orderByDesc('date')
            ->paginate($perPage);

        return EventResource::collection($events);
    }

    public function show(int $id): EventResource
    {
        $this->authorize('viewAny', Event::class);

        $event = Event::forBrand($this->tenantContext->brandId())
            ->whereKey($id)
            ->firstOrFail();

        $this->authorize('view', $event);

        return new EventResource($event);
    }
}
