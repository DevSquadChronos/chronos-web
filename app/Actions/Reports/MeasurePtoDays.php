<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\TimeEntry;

class MeasurePtoDays
{
    /**
     * @param array<int, int> $userIds
     * @return array<int, list<string>>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): array
    {
        if ($userIds === []) {
            return [];
        }

        $measured = [];

        TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to)
            ->pto()
            ->get(['user_id', 'started_at'])
            ->each(function (TimeEntry $entry) use (&$measured, $window): void {
                $measured[$entry->user_id][] = $entry->started_at->setTimezone($window->timezone)->toDateString();
            });

        return array_map(fn(array $dates) => array_values(array_unique($dates)), $measured);
    }
}
