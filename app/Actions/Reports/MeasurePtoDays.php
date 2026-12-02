<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;

class MeasurePtoDays
{
    /**
     * Paid PTO seconds per person and day, split at midnight of the report timezone:
     * a PTO that runs from 16/11 into 17/11 pays each day only the time it covers.
     *
     * @param array<int, int> $userIds
     * @return array<int, array<string, int>>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): array
    {
        if ($userIds === []) {
            return [];
        }

        $format   = new TimeEntry()->getDateFormat();
        $spans    = $window->daySpans();
        $measured = [];

        TimeEntry::query()
            ->whereIn('user_id', $userIds)
            ->pto()
            ->whereNotNull('ended_at')
            ->where('started_at', '<', $window->to->format($format))
            ->where('ended_at', '>', $window->from->format($format))
            ->get(['user_id', 'started_at', 'ended_at'])
            ->each(function (TimeEntry $entry) use (&$measured, $spans): void {
                $start = CarbonImmutable::instance($entry->started_at);
                $end   = CarbonImmutable::instance($entry->ended_at);

                foreach ($spans as $span) {
                    $seconds = min($end->getTimestamp(), $span['to']->getTimestamp()) - max($start->getTimestamp(), $span['from']->getTimestamp());

                    if ($seconds > 0) {
                        $measured[$entry->user_id][$span['date']] = ($measured[$entry->user_id][$span['date']] ?? 0) + $seconds;
                    }
                }
            });

        return $measured;
    }
}
