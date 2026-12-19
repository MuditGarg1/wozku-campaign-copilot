<?php

namespace App\Services;

use App\Models\Event;

class EventResolutionService
{
    /**
     * Resolve an event within the given brand without silently picking among ambiguous matches.
     *
     * @return array{
     *     status: 'none'|'resolved'|'ambiguous'|'not_found',
     *     event: ?Event,
     *     candidates: array<int, array{id: int, title: string, date: string}>
     * }
     */
    public function resolve(
        int $brandId,
        ?int $eventId = null,
        ?string $eventTitle = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array {
        $hasFilter = $eventId !== null
            || ($eventTitle !== null && trim($eventTitle) !== '')
            || $dateFrom !== null
            || $dateTo !== null;

        if (! $hasFilter) {
            return [
                'status' => 'none',
                'event' => null,
                'candidates' => [],
            ];
        }

        $query = Event::forBrand($brandId)
            ->select(['id', 'brand_id', 'title', 'date']);

        if ($eventId !== null) {
            $query->whereKey($eventId);
        }

        if ($eventTitle !== null && trim($eventTitle) !== '') {
            $escaped = $this->escapeLike(trim($eventTitle));
            $query->where('title', 'like', "%{$escaped}%");
        }

        if ($dateFrom !== null) {
            $query->whereDate('date', '>=', $dateFrom);
        }

        if ($dateTo !== null) {
            $query->whereDate('date', '<=', $dateTo);
        }

        $matches = $query
            ->orderByDesc('date')
            ->orderBy('id')
            ->get();

        if ($matches->isEmpty()) {
            return [
                'status' => 'not_found',
                'event' => null,
                'candidates' => [],
            ];
        }

        if ($matches->count() === 1) {
            return [
                'status' => 'resolved',
                'event' => $matches->first(),
                'candidates' => [],
            ];
        }

        return [
            'status' => 'ambiguous',
            'event' => null,
            'candidates' => $matches->map(fn (Event $event): array => [
                'id' => $event->id,
                'title' => $event->title,
                'date' => $event->date->toDateString(),
            ])->values()->all(),
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
