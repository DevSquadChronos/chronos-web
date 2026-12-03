<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\TimeEntry;
use Illuminate\Support\Collection;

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

        return TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->withoutPto()
            ->toBase()
            ->selectRaw("user_id, {$dayCase} as day, SUM(tracked_seconds) as seconds", $bindings)
            ->groupBy('user_id', 'day')
            ->orderBy('day')
            ->get()
            ->groupBy(fn(object $row) => (int) $row->user_id)
            ->map(fn(Collection $days) => $days->mapWithKeys(fn(object $row) => [(string) $row->day => (int) $row->seconds])->all())
            ->all();
    }
}
