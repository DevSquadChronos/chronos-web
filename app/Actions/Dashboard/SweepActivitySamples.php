<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SweepActivitySamples
{
    private const string OPEN_END = '9999-12-31 00:00:00';

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds The measured projects: their entries cover samples and their samples are `measured`; null for every project.
     * @param ?array<int, int> $sampleProjectIds Samples are read from sessions on these projects, a wider set than $projectIds when other averages need them; null for every project.
     * @param bool $includeRunning A running entry covers every sample after its start.
     * @param array<literal-string, array{0: literal-string, 1: array<int, mixed>}> $sampleColumns Extra sample columns: alias => [SQL expression on `activities`, bindings].
     * @return Builder rows of `user_id`, `idle` (seconds), `measured` (0/1: on the measured projects), `covered` (0/1: measured and inside an entry) and the extra columns; entry rows come along with NULL idle and extra columns, `measured` and `covered` 0
     */
    public function handle(array $userIds, DashboardWindowDTO $window, ?array $projectIds, ?array $sampleProjectIds, bool $includeRunning = true, array $sampleColumns = []): Builder
    {
        $format = new Activity()->getDateFormat();
        $from   = $window->from->format($format);
        $to     = $window->to->format($format);

        $entries = TimeEntry::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<', $to)
            ->when($includeRunning, fn($query) => $query->where(fn($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $from)))
            ->unless($includeRunning, fn($query) => $query->where('ended_at', '>', $from))
            ->when($projectIds !== null, fn($query) => $query->whereIn('project_id', $projectIds ?? []))
            ->toBase()
            ->selectRaw('user_id, started_at as at, 0 as is_sample, COALESCE(ended_at, ?) as reaches, NULL as idle', [self::OPEN_END]);

        $splitsSamples = $projectIds !== null && $projectIds !== [] && $sampleProjectIds !== $projectIds;

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->forPeopleOnProjects($userIds, $sampleProjectIds);

        $samples = Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $from)
            ->where('activities.captured_at', '<', $to)
            ->toBase()
            ->selectRaw(
                'sessions.user_id as user_id, activities.captured_at as at, 1 as is_sample, NULL as reaches, (100 - GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)) / 100 * ? as idle',
                [MeasureTrackedTime::ACTIVITY_SAMPLE_SECONDS],
            );

        if ($splitsSamples) {
            /** @var Organization $organization */
            $organization = tenant();

            $samples->selectRaw(
                'activities.tracking_session_id IN (SELECT tracking_sessions.id FROM tracking_sessions INNER JOIN tasks ON tasks.id = tracking_sessions.task_id'
                . ' WHERE tracking_sessions.organization_id = ? AND tasks.organization_id = ? AND tasks.project_id IN (' . str_repeat('?, ', count($projectIds) - 1) . '?)) as measured',
                [$organization->id, $organization->id, ...$projectIds],
            );
        } else {
            $samples->selectRaw($projectIds === [] ? '0 as measured' : '1 as measured');
        }

        $entries->selectRaw('0 as measured');

        foreach ($sampleColumns as $alias => [$expression, $bindings]) {
            $entries->selectRaw("NULL as {$alias}");
            $samples->selectRaw("{$expression} as {$alias}", $bindings);
        }

        $stream = DB::query()
            ->fromSub($entries->unionAll($samples), 'stream')
            ->select(['user_id', 'at', 'is_sample', 'idle', 'measured', ...array_keys($sampleColumns)])
            ->selectRaw('MAX(reaches) OVER (PARTITION BY user_id ORDER BY at, is_sample ROWS UNBOUNDED PRECEDING) as reach');

        return DB::query()
            ->fromSub($stream, 'swept')
            ->select(['user_id', 'idle', 'measured', ...array_keys($sampleColumns)])
            ->selectRaw('is_sample = 1 AND measured = 1 AND COALESCE(reach > at, 0) as covered');
    }
}
