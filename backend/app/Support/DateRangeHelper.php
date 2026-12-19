<?php

namespace App\Support;

use Carbon\Carbon;

class DateRangeHelper
{
    /**
     * Resolve the previous Monday-to-Sunday calendar week in the application's configured timezone.
     *
     * @return array{from: string, to: string}
     */
    public static function previousCalendarWeek(?Carbon $reference = null): array
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $now = ($reference ? $reference->copy() : Carbon::now($timezone))->setTimezone($timezone);

        $previousWeek = $now->copy()->subWeek();

        return [
            'from' => $previousWeek->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            'to' => $previousWeek->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
        ];
    }
}
