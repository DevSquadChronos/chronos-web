<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Builders\TimeEntriesBuilder;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BuildActivitySlotRows
{
    private const string RUNNING = 'PARTITION BY user_id ORDER BY at, is_sample ROWS UNBOUNDED PRECEDING';

    private const string PEAK = 'GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)';

    private const string PROJECT = 'CAST(COALESCE(project_id, 0) AS SIGNED)';

    private const string COVERING_PROJECTS = "CASE WHEN covering_entries <= 0 THEN '' WHEN covering_entries = 1 THEN CONCAT(',', covering_project_sum, ',') ELSE COALESCE(("
        . "SELECT CONCAT(',', GROUP_CONCAT(DISTINCT COALESCE(entries.project_id, 0) ORDER BY COALESCE(entries.project_id, 0) SEPARATOR ','), ',')"
        . ' FROM time_entries AS entries WHERE entries.organization_id = ? AND entries.user_id = swept.user_id AND entries.deleted_at IS NULL'
        . ' AND entries.started_at <= swept.at AND (entries.ended_at > swept.at OR (? = 1 AND entries.ended_at IS NULL))'
        . "), '') END";

    /**
     * @param array<int, int> $userIds
     */
    public function handle(array $userIds, CarbonInterface $from, CarbonInterface $to, bool $includeRunning = true): Builder
    {
        /** @var Organization $organization */
        $organization = tenant();
        $format       = new Activity()->getDateFormat();
        $start        = $from->format($format);
        $end          = $to->format($format);

        $entries = TimeEntry::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<', $end)
            ->when(
                $includeRunning,
                fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->where(fn(TimeEntriesBuilder $running): TimeEntriesBuilder => $running->whereNull('ended_at')->orWhere('ended_at', '>', $start)),
                fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->where('ended_at', '>', $start),
            );

        $starts = (clone $entries)
            ->toBase()
            ->selectRaw('user_id, started_at as at, 0 as is_sample, 1 as delta, ' . self::PROJECT . ' as project_delta')
            ->selectRaw('NULL as project_id, NULL as peak, NULL as in_meeting, NULL as in_timer_period');

        $ends = (clone $entries)
            ->where('ended_at', '<', $end)
            ->toBase()
            ->selectRaw('user_id, ended_at as at, 0 as is_sample, -1 as delta, -' . self::PROJECT . ' as project_delta')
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
            ->selectRaw('sessions.user_id as user_id, activities.captured_at as at, 1 as is_sample, 0 as delta, 0 as project_delta')
            ->selectRaw('COALESCE(tasks.project_id, 0) as project_id')
            ->selectRaw(self::PEAK . ' as peak')
            ->selectRaw('activities.meeting_app IS NOT NULL as in_meeting')
            ->selectRaw(
                'EXISTS (SELECT 1 FROM tracking_session_periods AS periods WHERE periods.tracking_session_id = activities.tracking_session_id'
                . ' AND periods.started_at <= activities.captured_at AND (periods.ended_at IS NULL OR periods.ended_at > activities.captured_at)) as in_timer_period',
            );

        $stream = DB::query()
            ->fromSub($starts->unionAll($ends)->unionAll($samples), 'stream')
            ->select('user_id', 'at', 'is_sample', 'project_id', 'peak', 'in_meeting', 'in_timer_period')
            ->selectRaw('SUM(delta) OVER (' . self::RUNNING . ') as covering_entries')
            ->selectRaw('SUM(project_delta) OVER (' . self::RUNNING . ') as covering_project_sum');

        $swept = DB::query()
            ->fromSub($stream, 'swept')
            ->where('is_sample', 1)
            ->select('user_id', 'project_id', 'peak', 'in_meeting', 'in_timer_period')
            ->selectRaw('DATE_SUB(at, INTERVAL (MINUTE(at) % 5) * 60 + SECOND(at) SECOND) as slot_start')
            ->selectRaw('covering_entries > 0 as covered')
            ->selectRaw(self::COVERING_PROJECTS . ' as covering_projects', [$organization->getTenantKey(), (int) $includeRunning]);

        return DB::query()
            ->fromSub($swept, 'samples')
            ->select('user_id', 'slot_start', 'project_id', 'covered', 'covering_projects', 'in_timer_period')
            ->selectRaw('COUNT(*) as samples, SUM(peak) as activity_sum')
            ->selectRaw('SUM(CASE WHEN in_meeting THEN 0 ELSE 100 - peak END) as idle_units, SUM(peak = 0 AND NOT in_meeting) as zero_samples, SUM(in_meeting) as meeting_samples')
            ->groupBy('user_id', 'slot_start', 'project_id', 'covered', 'covering_projects', 'in_timer_period');
    }
}
