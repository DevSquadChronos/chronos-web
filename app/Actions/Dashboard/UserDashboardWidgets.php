<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\TimeEntriesBuilder;
use App\DTO\Dashboard\UserDashboardWindowDTO;
use App\Enums\UserDashboardWidget;
use App\Http\Resources\CaptureResource;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class UserDashboardWidgets
{
    public const int ACTIVITY_SAMPLE_SECONDS = 60;

    private const int TOP_LIMIT = 5;

    private const int RECENT_SCREENCASTS = 7;

    private const string TRACKED_BETWEEN = 'COALESCE(SUM(CASE WHEN started_at >= ? AND started_at < ? THEN tracked_seconds ELSE 0 END), 0)';

    private const string MANUAL_BETWEEN = 'COALESCE(SUM(CASE WHEN started_at >= ? AND started_at < ? AND manually_adjusted_at IS NOT NULL THEN tracked_seconds ELSE 0 END), 0)';

    /** @return array<string, mixed> */
    public function resolve(UserDashboardWidget $widget, User $user, UserDashboardWindowDTO $window): array
    {
        return match ($widget) {
            UserDashboardWidget::Summary           => $this->summary($user, $window),
            UserDashboardWidget::Timeline          => $this->timeline($user, $window),
            UserDashboardWidget::RecentScreencasts => $this->recentScreencasts($user, $window),
            UserDashboardWidget::TopProjects       => $this->topProjects($user, $window),
            UserDashboardWidget::TopTasks          => $this->topTasks($user, $window),
        };
    }

    /** @return array{trackedSeconds: int, weekSeconds: int, monthSeconds: int, manualSeconds: int, idleSeconds: int} */
    public function summary(User $user, UserDashboardWindowDTO $window): array
    {
        $today      = CarbonImmutable::now($window->timezone)->startOfDay();
        $weekStart  = $today->startOfWeek(CarbonInterface::MONDAY)->utc();
        $monthStart = $today->startOfMonth()->utc();
        $tomorrow   = $today->addDay()->utc();

        $format = new TimeEntry()->getDateFormat();
        $range  = fn(CarbonInterface $from, CarbonInterface $to) => [$from->format($format), $to->format($format)];

        /** @var object{tracked_seconds: int|string, manual_seconds: int|string, week_seconds: int|string, month_seconds: int|string} $totals */
        $totals = $this->entries($user, $window->from->min($weekStart)->min($monthStart), $window->to->max($tomorrow))
            ->toBase()
            ->selectRaw(self::TRACKED_BETWEEN . ' as tracked_seconds', $range($window->from, $window->to))
            ->selectRaw(self::MANUAL_BETWEEN . ' as manual_seconds', $range($window->from, $window->to))
            ->selectRaw(self::TRACKED_BETWEEN . ' as week_seconds', $range($weekStart, $tomorrow))
            ->selectRaw(self::TRACKED_BETWEEN . ' as month_seconds', $range($monthStart, $tomorrow))
            ->first();

        $trackedSeconds = (int) $totals->tracked_seconds;

        return [
            'trackedSeconds' => $trackedSeconds,
            'weekSeconds'    => (int) $totals->week_seconds,
            'monthSeconds'   => (int) $totals->month_seconds,
            'manualSeconds'  => (int) $totals->manual_seconds,
            'idleSeconds'    => min($this->idleSamples($user, $window) * self::ACTIVITY_SAMPLE_SECONDS, $trackedSeconds),
        ];
    }

    /**
     * @return array{days: array<int, array{
     *     date: string,
     *     startedAt: ?string,
     *     finishedAt: ?string,
     *     bands: array<int, array{id: int, startedAt: string, endedAt: string, isManuallyAdjusted: bool, label: string}>,
     * }>}
     */
    public function timeline(User $user, UserDashboardWindowDTO $window): array
    {
        $entriesByDay = $this->entries($user, $window->from, $window->to)
            ->whereNotNull('ended_at')
            ->with('project:id,name')
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'project_id', 'started_at', 'ended_at', 'manually_adjusted_at'])
            ->groupBy(fn(TimeEntry $entry) => $entry->started_at->copy()->setTimezone($window->timezone)->toDateString());

        return [
            'days' => array_map(
                fn(string $date) => $this->timelineDay($date, $entriesByDay->get($date, new EloquentCollection())),
                $window->days(),
            ),
        ];
    }

    /** @return array{data: array<int, array<string, mixed>>} */
    public function recentScreencasts(User $user, UserDashboardWindowDTO $window): array
    {
        $format = new Screenshot()->getDateFormat();

        $screenshots = Screenshot::query()
            ->whereHas('timeEntry', fn(Builder $entries) => $entries->where('user_id', $user->id))
            ->where('captured_at', '>=', $window->from->format($format))
            ->where('captured_at', '<', $window->to->format($format))
            ->orderByDesc('captured_at')
            ->orderBy('display_index')
            ->orderBy('id')
            ->limit(self::RECENT_SCREENCASTS)
            ->get();

        /** @var array<int, array<string, mixed>> $data */
        $data = CaptureResource::collection($screenshots)->resolve();

        return ['data' => $data];
    }

    /** @return array{totalSeconds: int, slices: array<int, array{key: string, label: string, seconds: int, percentage: int}>} */
    public function topProjects(User $user, UserDashboardWindowDTO $window): array
    {
        /** @var Collection<int, object{project_id: int|string, seconds: int|string}> $totals */
        $totals = $this->entries($user, $window->from, $window->to)
            ->toBase()
            ->select('project_id')
            ->selectRaw('SUM(tracked_seconds) as seconds')
            ->groupBy('project_id')
            ->havingRaw('SUM(tracked_seconds) > 0')
            ->get();

        if ($totals->isEmpty()) {
            return ['totalSeconds' => 0, 'slices' => []];
        }

        $labels = $this->projectNames($totals->pluck('project_id'));

        $ranked = $totals
            ->map(fn(object $row) => [
                'key'     => (string) $row->project_id,
                'label'   => $labels[(int) $row->project_id] ?? 'Unknown',
                'seconds' => (int) $row->seconds,
            ])
            ->sort(fn(array $a, array $b) => $b['seconds'] <=> $a['seconds'] ?: $a['label'] <=> $b['label'])
            ->values();

        $totalSeconds = (int) $ranked->sum('seconds');
        $otherSeconds = (int) $ranked->slice(self::TOP_LIMIT)->sum('seconds');

        $slices = $ranked->take(self::TOP_LIMIT)
            ->when($otherSeconds > 0, fn(Collection $slices) => $slices->push(['key' => 'other', 'label' => 'Other', 'seconds' => $otherSeconds]))
            ->map(fn(array $slice) => [...$slice, 'percentage' => (int) round($slice['seconds'] / $totalSeconds * 100)])
            ->values()
            ->all();

        return ['totalSeconds' => $totalSeconds, 'slices' => $slices];
    }

    /** @return array{tasks: array<int, array{key: string, title: ?string, projectId: int, projectName: string, seconds: int}>} */
    public function topTasks(User $user, UserDashboardWindowDTO $window): array
    {
        /** @var Collection<int, object{project_id: int|string, task_id: int|string|null, seconds: int|string}> $totals */
        $totals = $this->entries($user, $window->from, $window->to)
            ->toBase()
            ->select('project_id', 'task_id')
            ->selectRaw('SUM(tracked_seconds) as seconds')
            ->groupBy('project_id', 'task_id')
            ->havingRaw('SUM(tracked_seconds) > 0')
            ->orderByDesc('seconds')
            ->orderBy('project_id')
            ->orderBy('task_id')
            ->limit(self::TOP_LIMIT)
            ->get();

        $projectNames = $this->projectNames($totals->pluck('project_id'));

        /** @var array<int, string> $taskTitles */
        $taskTitles = Task::query()->whereIn('id', $totals->pluck('task_id')->filter())->pluck('title', 'id')->all();

        $tasks = $totals
            ->map(function (object $row) use ($projectNames, $taskTitles) {
                $projectId = (int) $row->project_id;
                $taskId    = $row->task_id === null ? null : (int) $row->task_id;

                return [
                    'key'         => "{$projectId}:" . ($taskId ?? 'none'),
                    'title'       => $taskId === null ? null : ($taskTitles[$taskId] ?? null),
                    'projectId'   => $projectId,
                    'projectName' => $projectNames[$projectId] ?? 'Unknown',
                    'seconds'     => (int) $row->seconds,
                ];
            })
            ->all();

        return ['tasks' => $tasks];
    }

    /**
     * @param EloquentCollection<int, TimeEntry> $entries
     *
     * @return array{
     *     date: string,
     *     startedAt: ?string,
     *     finishedAt: ?string,
     *     bands: array<int, array{id: int, startedAt: string, endedAt: string, isManuallyAdjusted: bool, label: string}>,
     * }
     */
    private function timelineDay(string $date, EloquentCollection $entries): array
    {
        $bands      = [];
        $finishedAt = null;

        foreach ($entries as $entry) {
            /** @var Carbon $endedAt */
            $endedAt    = $entry->ended_at;
            $finishedAt = $finishedAt === null ? $endedAt : $finishedAt->max($endedAt);

            $bands[] = [
                'id'                 => $entry->id,
                'startedAt'          => $entry->started_at->toIso8601ZuluString('millisecond'),
                'endedAt'            => $endedAt->toIso8601ZuluString('millisecond'),
                'isManuallyAdjusted' => $entry->isManuallyAdjusted(),
                'label'              => $entry->project->name,
            ];
        }

        return [
            'date'       => $date,
            'startedAt'  => $entries->first()?->started_at->toIso8601ZuluString('millisecond'),
            'finishedAt' => $finishedAt?->toIso8601ZuluString('millisecond'),
            'bands'      => $bands,
        ];
    }

    private function entries(User $user, CarbonInterface $from, CarbonInterface $to): TimeEntriesBuilder
    {
        $format = new TimeEntry()->getDateFormat();

        return TimeEntry::query()
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format));
    }

    private function idleSamples(User $user, UserDashboardWindowDTO $window): int
    {
        $format = new Activity()->getDateFormat();

        return Activity::query()
            ->whereIn('tracking_session_id', TrackingSession::query()->where('user_id', $user->id)->select('id'))
            ->where('mouse_activity_percent', 0)
            ->where('keyboard_activity_percent', 0)
            ->where('captured_at', '>=', $window->from->format($format))
            ->where('captured_at', '<', $window->to->format($format))
            ->count();
    }

    /**
     * @param Collection<int, int|string> $projectIds
     *
     * @return array<int, string>
     */
    private function projectNames(Collection $projectIds): array
    {
        /** @var array<int, string> $names */
        $names = Project::query()->whereIn('id', $projectIds)->pluck('name', 'id')->all();

        return $names;
    }
}
