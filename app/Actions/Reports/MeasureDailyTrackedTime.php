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

        $days     = $window->daySpans();
        $format   = new TimeEntry()->getDateFormat();
        $bindings = [];

        foreach ($days as $day) {
            $bindings[] = $day['from']->format($format);
            $bindings[] = $day['to']->format($format);
            $bindings[] = $day['date'];
        }

        $measured = [];

        TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->withoutPto()
            ->toBase()
            ->selectRaw('user_id, CASE' . str_repeat(' WHEN started_at >= ? AND started_at < ? THEN ?', count($days)) . ' END as day, SUM(tracked_seconds) as seconds', $bindings)
            ->groupBy('user_id', 'day')
            ->orderBy('day')
            ->get()
            ->each(function (object $row) use (&$measured): void {
                $measured[(int) $row->user_id][(string) $row->day] = (int) $row->seconds;
            });

        return $measured;
    }
}
