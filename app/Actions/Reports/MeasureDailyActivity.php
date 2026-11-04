<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\Task;
use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Builder;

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

        $days     = $window->daySpans();
        $format   = new Activity()->getDateFormat();
        $bindings = [];

        foreach ($days as $day) {
            $bindings[] = $day['from']->format($format);
            $bindings[] = $day['to']->format($format);
            $bindings[] = $day['date'];
        }

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', $userIds)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')));

        $measured = [];

        Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $window->from->format($format))
            ->where('activities.captured_at', '<', $window->to->format($format))
            ->toBase()
            ->selectRaw('sessions.user_id as user_id, CASE' . str_repeat(' WHEN activities.captured_at >= ? AND activities.captured_at < ? THEN ?', count($days)) . ' END as day', $bindings)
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
