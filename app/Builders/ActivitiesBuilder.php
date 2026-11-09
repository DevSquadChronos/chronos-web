<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Activity;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * @extends Builder<Activity>
 */
class ActivitiesBuilder extends Builder
{
    private const string MINUTE_ACTIVITY = 'GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)';

    /**
     * Minutes captured between `$from` and `$to` that are still tracked time: inside one of their own session's timer periods
     * (minutes discarded at the idle prompt have none) and inside one of the person's time entries that was not deleted or trimmed away.
     *
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     */
    public function insideTrackedTime(array $userIds, CarbonInterface $from, CarbonInterface $to, ?array $projectIds): self
    {
        $format   = $this->getModel()->getDateFormat();
        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', $userIds)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')));

        $entries = TimeEntry::query()
            ->select('user_id', 'started_at', 'ended_at')
            ->whereIn('user_id', $userIds)
            ->overlapping($from, $to)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('project_id', $projectIds ?? []));

        return $this
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->join('tracking_session_periods as periods', fn(JoinClause $join) => $join
                ->on('periods.tracking_session_id', '=', 'activities.tracking_session_id')
                ->on('periods.started_at', '<=', 'activities.captured_at')
                ->where(fn(JoinClause $query) => $query
                    ->whereNull('periods.ended_at')
                    ->orWhereColumn('periods.ended_at', '>', 'activities.captured_at')))
            ->joinSub($entries, 'entries', fn(JoinClause $join) => $join
                ->on('entries.user_id', '=', 'sessions.user_id')
                ->on('entries.started_at', '<=', 'activities.captured_at')
                ->where(fn(JoinClause $query) => $query
                    ->whereNull('entries.ended_at')
                    ->orWhereColumn('entries.ended_at', '>', 'activities.captured_at')))
            ->where('activities.captured_at', '>=', $from->format($format))
            ->where('activities.captured_at', '<', $to->format($format));
    }

    /** Adds the summed minute activity (the higher of mouse and keyboard) and the minute count, per group. */
    public function selectActivityTotals(): self
    {
        return $this
            ->selectRaw('SUM(' . self::MINUTE_ACTIVITY . ') as activity_sum')
            ->selectRaw('COUNT(*) as minutes');
    }
}
