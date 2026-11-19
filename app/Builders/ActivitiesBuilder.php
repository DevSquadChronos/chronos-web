<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Activity;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * @extends Builder<Activity>
 */
class ActivitiesBuilder extends Builder
{
    private const string MINUTE_ACTIVITY = 'GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)';

    /**
     * Minutes captured between `$from` and `$to` that are still tracked time: inside one of their own session's timer periods
     * (minutes discarded at the idle prompt have none) and inside one of the person's time entries that was not deleted or trimmed away.
     * The person is available as `spans.user_id`.
     *
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     */
    public function insideTrackedTime(array $userIds, CarbonInterface $from, CarbonInterface $to, ?array $projectIds): self
    {
        $format   = $this->getModel()->getDateFormat();
        $window   = [$from->format($format), $to->format($format)];
        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', $userIds)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')));

        $entries = TimeEntry::query()
            ->select('user_id', 'started_at', 'ended_at')
            ->whereIn('user_id', $userIds)
            ->overlapping($from, $to)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('project_id', $projectIds ?? []));

        // Each timer period clipped to the time entry covering it. DISTINCT keeps MySQL from merging this small table into the
        // outer query, so every span reads its activity rows as one bounded range of the (tracking_session_id, captured_at) index.
        $spans = DB::query()
            ->distinct()
            ->from('tracking_session_periods as periods')
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'periods.tracking_session_id')
            ->joinSub($entries, 'entries', fn(JoinClause $join) => $join
                ->on('entries.user_id', '=', 'sessions.user_id')
                ->whereRaw('entries.started_at < COALESCE(periods.ended_at, CAST(? AS DATETIME(3)))', [$window[1]])
                ->whereRaw('COALESCE(entries.ended_at, CAST(? AS DATETIME(3))) > periods.started_at', [$window[1]]))
            ->where('periods.started_at', '<', $window[1])
            ->where(fn(QueryBuilder $query) => $query->whereNull('periods.ended_at')->orWhere('periods.ended_at', '>', $window[0]))
            ->select('periods.tracking_session_id', 'sessions.user_id')
            ->selectRaw('GREATEST(periods.started_at, entries.started_at, CAST(? AS DATETIME(3))) as started_at', [$window[0]])
            ->selectRaw(
                'LEAST(COALESCE(periods.ended_at, CAST(? AS DATETIME(3))), COALESCE(entries.ended_at, CAST(? AS DATETIME(3))), CAST(? AS DATETIME(3))) as ended_at',
                [$window[1], $window[1], $window[1]],
            );

        return $this
            ->joinSub($spans, 'spans', fn(JoinClause $join) => $join
                ->on('spans.tracking_session_id', '=', 'activities.tracking_session_id')
                ->on('activities.captured_at', '>=', 'spans.started_at')
                ->on('activities.captured_at', '<', 'spans.ended_at'))
            ->where('activities.captured_at', '>=', $window[0])
            ->where('activities.captured_at', '<', $window[1]);
    }

    /** Adds the summed minute activity (the higher of mouse and keyboard) and the minute count, per group. */
    public function selectActivityTotals(): self
    {
        return $this
            ->selectRaw('SUM(' . self::MINUTE_ACTIVITY . ') as activity_sum')
            ->selectRaw('COUNT(*) as minutes');
    }
}
