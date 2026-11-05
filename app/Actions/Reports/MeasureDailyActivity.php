<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\TrackingSession;

class MeasureDailyActivity
{
    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     * @return array<int, array<string, float>>
     */
    public function handle(array $userIds, DashboardWindowDTO $window, ?array $projectIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $format               = new Activity()->getDateFormat();
        [$dayCase, $bindings] = DashboardWindowDTO::dayCase($window->daySpans(), 'activities.captured_at', $format);

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->forPeopleOnProjects($userIds, $projectIds);

        $measured = [];

        Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $window->from->format($format))
            ->where('activities.captured_at', '<', $window->to->format($format))
            ->toBase()
            ->selectRaw("sessions.user_id as user_id, {$dayCase} as day", $bindings)
            ->selectRaw('AVG(GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)) as activity')
            ->groupBy('sessions.user_id', 'day')
            ->orderBy('day')
            ->get()
            ->each(function (object $row) use (&$measured): void {
                $measured[(int) $row->user_id][(string) $row->day] = (float) $row->activity;
            });

        return $measured;
    }
}
