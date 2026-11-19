<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Builders\TimeEntriesBuilder;
use App\Models\Activity;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Groups people's raw activity samples into the shape of `activity_slots` rows: one row per person, 5-minute UTC slot and
 * combination of sample project, entry coverage, covering project and timer period.
 *
 * Entries and samples share one stream per person, ordered by time with an entry before a sample at the same instant.
 * The running maximum of the entries' ends tells whether some entry that started at or before a sample still covers
 * it, overlaps included. The running maximum of a key that sorts by start then carries the project of the latest-started
 * entry, which is the covering entry whenever a person's entries do not overlap. Samples captured during a meeting count
 * as activity but never as idle.
 */
class BuildActivitySlotRows
{
    private const string OPEN_END = '9999-12-31 00:00:00';

    private const string RUNNING = 'PARTITION BY user_id ORDER BY at, is_sample ROWS UNBOUNDED PRECEDING';

    private const string PEAK = 'GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)';

    /**
     * @param array<int, int> $userIds
     * @param bool $includeRunning a running entry covers every sample after its start; the External API ignores them
     *
     * @return Builder rows of user_id, slot_start, project_id, covered, covering_project_id, in_timer_period, samples, activity_sum, idle_units, zero_samples, meeting_samples
     */
    public function handle(array $userIds, CarbonInterface $from, CarbonInterface $to, bool $includeRunning = true): Builder
    {
        $format = new Activity()->getDateFormat();
        $start  = $from->format($format);
        $end    = $to->format($format);

        $entries = TimeEntry::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<', $end)
            ->when(
                $includeRunning,
                fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->where(fn(TimeEntriesBuilder $running): TimeEntriesBuilder => $running->whereNull('ended_at')->orWhere('ended_at', '>', $start)),
                fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->where('ended_at', '>', $start),
            )
            ->toBase()
            ->selectRaw('user_id, started_at as at, 0 as is_sample, COALESCE(ended_at, ?) as reaches', [self::OPEN_END])
            ->selectRaw("CONCAT(DATE_FORMAT(started_at, '%Y%m%d%H%i%s%f'), LPAD(COALESCE(project_id, 0), 20, '0')) as entry_key")
            ->selectRaw('NULL as project_id, NULL as peak, NULL as in_meeting, NULL as in_timer_period');

        $sessions = TrackingSession::query()
            ->select('id', 'user_id', 'task_id')
            ->whereIn('user_id', $userIds);

        $samples = Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->leftJoinSub(Task::query()->select('id', 'project_id'), 'tasks', 'tasks.id', '=', 'sessions.task_id')
            ->where('activities.captured_at', '>=', $start)
            ->where('activities.captured_at', '<', $end)
            ->toBase()
            ->selectRaw('sessions.user_id as user_id, activities.captured_at as at, 1 as is_sample, NULL as reaches, NULL as entry_key')
            ->selectRaw('COALESCE(tasks.project_id, 0) as project_id')
            ->selectRaw(self::PEAK . ' as peak')
            ->selectRaw('activities.meeting_app IS NOT NULL as in_meeting')
            ->selectRaw(
                'EXISTS (SELECT 1 FROM tracking_session_periods AS periods WHERE periods.tracking_session_id = activities.tracking_session_id'
                . ' AND periods.started_at <= activities.captured_at AND (periods.ended_at IS NULL OR periods.ended_at > activities.captured_at)) as in_timer_period',
            );

        $stream = DB::query()
            ->fromSub($entries->unionAll($samples), 'stream')
            ->select('user_id', 'at', 'is_sample', 'project_id', 'peak', 'in_meeting', 'in_timer_period')
            ->selectRaw('MAX(reaches) OVER (' . self::RUNNING . ') as reach')
            ->selectRaw('MAX(entry_key) OVER (' . self::RUNNING . ') as latest_entry_key');

        $swept = DB::query()
            ->fromSub($stream, 'swept')
            ->where('is_sample', 1)
            ->select('user_id', 'project_id', 'peak', 'in_meeting', 'in_timer_period')
            ->selectRaw('DATE_SUB(at, INTERVAL (MINUTE(at) % 5) * 60 + SECOND(at) SECOND) as slot_start')
            ->selectRaw('COALESCE(reach > at, 0) as covered')
            ->selectRaw('CASE WHEN reach > at THEN CAST(SUBSTRING(latest_entry_key, 21) AS UNSIGNED) ELSE 0 END as covering_project_id');

        return DB::query()
            ->fromSub($swept, 'samples')
            ->select('user_id', 'slot_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period')
            ->selectRaw('COUNT(*) as samples, SUM(peak) as activity_sum')
            ->selectRaw('SUM(CASE WHEN in_meeting THEN 0 ELSE 100 - peak END) as idle_units, SUM(peak = 0 AND NOT in_meeting) as zero_samples, SUM(in_meeting) as meeting_samples')
            ->groupBy('user_id', 'slot_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period');
    }
}
