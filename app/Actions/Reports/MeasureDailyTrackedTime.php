<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\TimeEntry;

class MeasureDailyTrackedTime
{
    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     * @return array<int, array<string, int>>
     */
    public function handle(array $userIds, DashboardWindowDTO $window, ?array $projectIds): array
    {
        if ($userIds === []) {
            return [];
        }

        [$dayCase, $bindings] = DashboardWindowDTO::dayCase($window->daySpans(), 'started_at', new TimeEntry()->getDateFormat());

        $measured = [];

        TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->withoutPto()
            ->toBase()
            ->selectRaw("user_id, {$dayCase} as day, SUM(tracked_seconds) as seconds", $bindings)
            ->groupBy('user_id', 'day')
            ->orderBy('day')
            ->get()
            ->each(function (object $row) use (&$measured): void {
                $measured[(int) $row->user_id][(string) $row->day] = (int) $row->seconds;
            });

        return $measured;
    }
}
