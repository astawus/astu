<?php

namespace App\Services;

use App\Models\TimetableSession;
use Illuminate\Support\Collection;

class TimetableService
{
    /**
     * Build weekly timetable rows grouped by time slot and indexed by ISO day number.
     *
     * @param  Collection<int, TimetableSession>  $sessions
     * @return array<int, array{start: string, end: string, label: string, days: array<int, TimetableSession>}>
     */
    public function grid(Collection $sessions): array
    {
        return $sessions
            ->groupBy(fn (TimetableSession $session): string => substr((string) $session->start_time, 0, 5).'-'.substr((string) $session->end_time, 0, 5))
            ->sortKeys()
            ->map(function (Collection $group, string $key): array {
                [$start, $end] = explode('-', $key, 2);

                return [
                    'start' => $start,
                    'end' => $end,
                    'label' => $start.' - '.$end,
                    'days' => $group->keyBy(fn (TimetableSession $session): int => (int) $session->day_of_week)->all(),
                ];
            })
            ->values()
            ->all();
    }
}
