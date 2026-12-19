<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Participant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ParticipantSearchService
{
    public function __construct(
        private readonly EventResolutionService $eventResolutionService,
    ) {
    }

    /**
     * Paginated participant search for HTTP API consumption.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function searchPaginated(int $brandId, array $filters): array
    {
        $prepared = $this->prepareQuery($brandId, $filters);

        if ($prepared['status'] !== 'ok') {
            return $prepared;
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 50);

        /** @var LengthAwarePaginator $paginator */
        $paginator = $prepared['query']->paginate($perPage);

        return [
            'status' => 'ok',
            'paginator' => $paginator,
            'total' => $paginator->total(),
            'resolved_event' => $prepared['resolved_event'],
            'applied_filters' => $prepared['applied_filters'],
        ];
    }

    /**
     * Unpaginated internal search for AI tools and campaign recipient selection.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function searchMatchingRecipients(int $brandId, array $filters): array
    {
        $prepared = $this->prepareQuery($brandId, $filters);

        if ($prepared['status'] !== 'ok') {
            return [
                ...$prepared,
                'total' => 0,
                'participant_ids' => [],
                'participants' => [],
            ];
        }

        $participants = $prepared['query']->get();

        return [
            'status' => 'ok',
            'total' => $participants->count(),
            'participant_ids' => $participants->pluck('id')->all(),
            'participants' => $participants->map(fn (Participant $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'email' => $p->email,
            ])->values()->all(),
            'resolved_event' => $prepared['resolved_event'],
            'applied_filters' => $prepared['applied_filters'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function prepareQuery(int $brandId, array $filters): array
    {
        $search = isset($filters['search']) ? trim((string) $filters['search']) : null;
        $name = isset($filters['name']) ? trim((string) $filters['name']) : null;
        $email = isset($filters['email']) ? trim((string) $filters['email']) : null;
        $eventId = isset($filters['event_id']) && $filters['event_id'] !== '' ? (int) $filters['event_id'] : null;
        $eventTitle = isset($filters['event_title']) ? trim((string) $filters['event_title']) : null;
        $dateFrom = isset($filters['event_date_from']) && $filters['event_date_from'] !== '' ? (string) $filters['event_date_from'] : null;
        $dateTo = isset($filters['event_date_to']) && $filters['event_date_to'] !== '' ? (string) $filters['event_date_to'] : null;
        $attendanceStatus = (string) ($filters['attendance_status'] ?? 'any');
        $reviewStatus = (string) ($filters['review_status'] ?? 'any');

        $appliedFilters = array_filter([
            'search' => $search ?: null,
            'name' => $name ?: null,
            'email' => $email ?: null,
            'event_id' => $eventId,
            'event_title' => $eventTitle ?: null,
            'event_date_from' => $dateFrom,
            'event_date_to' => $dateTo,
            'attendance_status' => $attendanceStatus !== 'any' ? $attendanceStatus : null,
            'review_status' => $reviewStatus !== 'any' ? $reviewStatus : null,
        ], fn ($value) => $value !== null);

        $resolution = $this->eventResolutionService->resolve(
            brandId: $brandId,
            eventId: $eventId,
            eventTitle: $eventTitle,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
        );

        if ($resolution['status'] === 'ambiguous') {
            return [
                'status' => 'ambiguous_event',
                'code' => 'AMBIGUOUS_EVENT',
                'message' => 'Multiple events match the provided criteria. Please select a specific event.',
                'candidates' => $resolution['candidates'],
                'resolved_event' => null,
                'applied_filters' => $appliedFilters,
            ];
        }

        if ($resolution['status'] === 'not_found') {
            return [
                'status' => 'event_not_found',
                'code' => 'EVENT_NOT_FOUND',
                'message' => 'No matching event was found for your brand.',
                'candidates' => [],
                'resolved_event' => null,
                'applied_filters' => $appliedFilters,
            ];
        }

        /** @var ?Event $resolvedEvent */
        $resolvedEvent = $resolution['event'];

        if (($attendanceStatus !== 'any' || $reviewStatus !== 'any') && $resolvedEvent === null) {
            return [
                'status' => 'event_required',
                'code' => 'EVENT_REQUIRED',
                'message' => 'An unambiguous event must be specified when filtering by attendance or review status.',
                'candidates' => [],
                'resolved_event' => null,
                'applied_filters' => $appliedFilters,
            ];
        }

        $query = Participant::forBrand($brandId)
            ->select(['id', 'brand_id', 'name', 'email', 'created_at'])
            ->orderBy('id');

        if ($search !== null && $search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function (Builder $q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('email', 'like', "%{$escaped}%");
            });
        }

        if ($name !== null && $name !== '') {
            $escaped = $this->escapeLike($name);
            $query->where('name', 'like', "%{$escaped}%");
        }

        if ($email !== null && $email !== '') {
            $escaped = $this->escapeLike($email);
            $query->where('email', 'like', "%{$escaped}%");
        }

        if ($resolvedEvent !== null) {
            $eventIdValue = $resolvedEvent->id;

            $query->with([
                'attendances' => fn ($q) => $q->forBrand($brandId)->where('event_id', $eventIdValue),
                'reviews' => fn ($q) => $q->forBrand($brandId)->where('event_id', $eventIdValue),
            ]);

            if ($attendanceStatus === 'attended') {
                $query->whereHas('attendances', function (Builder $q) use ($brandId, $eventIdValue): void {
                    $q->forBrand($brandId)
                        ->where('event_id', $eventIdValue)
                        ->where('attended', true);
                });
            } elseif ($attendanceStatus === 'not_attended') {
                $query->whereHas('attendances', function (Builder $q) use ($brandId, $eventIdValue): void {
                    $q->forBrand($brandId)
                        ->where('event_id', $eventIdValue)
                        ->where('attended', false);
                });
            }

            if ($reviewStatus === 'reviewed') {
                $query->whereHas('reviews', function (Builder $q) use ($brandId, $eventIdValue): void {
                    $q->forBrand($brandId)->where('event_id', $eventIdValue);
                });
            } elseif ($reviewStatus === 'not_reviewed') {
                $query->whereDoesntHave('reviews', function (Builder $q) use ($brandId, $eventIdValue): void {
                    $q->forBrand($brandId)->where('event_id', $eventIdValue);
                });
            }

            if ($attendanceStatus === 'any' && $reviewStatus === 'any') {
                $query->whereHas('attendances', function (Builder $q) use ($brandId, $eventIdValue): void {
                    $q->forBrand($brandId)->where('event_id', $eventIdValue);
                });
            }
        }

        return [
            'status' => 'ok',
            'query' => $query,
            'resolved_event' => $resolvedEvent ? [
                'id' => $resolvedEvent->id,
                'title' => $resolvedEvent->title,
                'date' => $resolvedEvent->date->toDateString(),
            ] : null,
            'applied_filters' => $appliedFilters,
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
