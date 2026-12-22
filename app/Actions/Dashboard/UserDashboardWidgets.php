<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Actions\TimeEntries\ResolveManualSpans;
use App\Builders\TimeEntriesBuilder;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\UserDashboardWidget;
use App\Http\Resources\CaptureResource;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

class UserDashboardWidgets
{
    private const int RECENT_SCREENCASTS = 6;

    private const string TRACKED_BETWEEN = 'COALESCE(SUM(CASE WHEN started_at >= ? AND started_at < ? THEN tracked_seconds ELSE 0 END), 0)';

    public function __construct(
        private readonly RankTrackedTime $rankTrackedTime,
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly ResolveManualSpans $resolveManualSpans,
    ) {}

    /** @return array<string, mixed> */
    public function resolve(UserDashboardWidget $widget, User $user, DashboardWindowDTO $window): array
    {
        return match ($widget) {
            UserDashboardWidget::Summary           => $this->summary($user, $window),
            UserDashboardWidget::Timeline          => $this->timeline($user, $window),
            UserDashboardWidget::RecentScreencasts => $this->recentScreencasts($user, $window),
            UserDashboardWidget::TopProjects       => $this->topProjects($user, $window),
            UserDashboardWidget::TopTasks          => $this->topTasks($user, $window),
        };
    }

    /** @return array{trackedSeconds: int, weekSeconds: int, dailyAverageSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int} */
    public function summary(User $user, DashboardWindowDTO $window): array
    {
        $today     = CarbonImmutable::now($window->timezone)->startOfDay();
        $weekStart = $today->startOfWeek(CarbonInterface::MONDAY)->utc();
        $tomorrow  = $today->addDay()->utc();

        $format = new TimeEntry()->getDateFormat();

        /** @var object{week_seconds: int|string} $toDate */
        $toDate = $this->entries($user, $weekStart, $tomorrow)
            ->toBase()
            ->selectRaw(self::TRACKED_BETWEEN . ' as week_seconds', [$weekStart->format($format), $tomorrow->format($format)])
            ->first();

        $measured = $this->measureTrackedTime->perPerson([$user->id], $window)[$user->id];

        $trackedDays = $this->entries($user, $window->from, $window->to)
            ->where('tracked_seconds', '>', 0)
            ->pluck('started_at')
            ->map(fn(CarbonInterface $startedAt) => $startedAt->copy()->setTimezone($window->timezone)->toDateString())
            ->unique()
            ->count();

        return [
            'trackedSeconds'      => $measured['trackedSeconds'],
            'weekSeconds'         => (int) $toDate->week_seconds,
            'dailyAverageSeconds' => $trackedDays === 0 ? 0 : intdiv($measured['trackedSeconds'], $trackedDays),
            'manualSeconds'       => $measured['manualSeconds'],
            'idleSeconds'         => $measured['idleSeconds'],
            'meetingSeconds'      => $measured['meetingSeconds'],
        ];
    }

    /**
     * @return array{days: array<int, array{
     *     date: string,
     *     startedAt: ?string,
     *     finishedAt: ?string,
     *     trackedSeconds: int,
     *     bands: array<int, array{id: int, startedAt: string, endedAt: string, manualSpans: list<array{startedAt: string, endedAt: string}>, isPto: bool, label: string}>,
     * }>}
     */
    public function timeline(User $user, DashboardWindowDTO $window): array
    {
        $entries = $this->entries($user, $window->from, $window->to)
            ->whereNotNull('ended_at')
            ->with('project:id,name')
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'project_id', 'started_at', 'ended_at', 'tracked_seconds', 'manually_adjusted_at', 'source', 'deleted_at']);

        $manualSpans  = $this->resolveManualSpans->handle($entries);
        $entriesByDay = $entries->groupBy(fn(TimeEntry $entry) => $entry->started_at->copy()->setTimezone($window->timezone)->toDateString());

        return [
            'days' => array_map(
                fn(string $date) => $this->timelineDay($date, $entriesByDay->get($date, new EloquentCollection()), $manualSpans),
                $window->days(),
            ),
        ];
    }

    /** @return array{data: array<int, array<string, mixed>>} */
    public function recentScreencasts(User $user, DashboardWindowDTO $window): array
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
    public function topProjects(User $user, DashboardWindowDTO $window): array
    {
        return $this->rankTrackedTime->projects($this->entries($user, $window->from, $window->to));
    }

    /** @return array{tasks: array<int, array{key: string, title: ?string, projectId: int, projectName: string, seconds: int}>} */
    public function topTasks(User $user, DashboardWindowDTO $window): array
    {
        return $this->rankTrackedTime->tasks($this->entries($user, $window->from, $window->to));
    }

    /**
     * @param EloquentCollection<int, TimeEntry>                        $entries
     * @param array<int, list<array{startedAt: string, endedAt: string}>> $manualSpans
     *
     * @return array{
     *     date: string,
     *     startedAt: ?string,
     *     finishedAt: ?string,
     *     trackedSeconds: int,
     *     bands: array<int, array{id: int, startedAt: string, endedAt: string, manualSpans: list<array{startedAt: string, endedAt: string}>, isPto: bool, label: string}>,
     * }
     */
    private function timelineDay(string $date, EloquentCollection $entries, array $manualSpans): array
    {
        $bands      = [];
        $finishedAt = null;
        $counted    = $entries->reject(fn(TimeEntry $entry): bool => $entry->hasNoCountedTime());

        foreach ($counted as $entry) {
            /** @var Carbon $endedAt */
            $endedAt    = $entry->ended_at;
            $finishedAt = $finishedAt === null ? $endedAt : $finishedAt->max($endedAt);

            $bands[] = [
                'id'          => $entry->id,
                'startedAt'   => $entry->started_at->toIso8601ZuluString('millisecond'),
                'endedAt'     => $endedAt->toIso8601ZuluString('millisecond'),
                'manualSpans' => $manualSpans[$entry->id] ?? [],
                'isPto'       => $entry->isPto(),
                'label'       => $entry->project->name ?? __('PTO'),
            ];
        }

        return [
            'date'           => $date,
            'startedAt'      => $counted->first()?->started_at->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $finishedAt?->toIso8601ZuluString('millisecond'),
            'trackedSeconds' => (int) $entries->sum('tracked_seconds'),
            'bands'          => $bands,
        ];
    }

    private function entries(User $user, CarbonInterface $from, CarbonInterface $to): TimeEntriesBuilder
    {
        return TimeEntry::query()->forPeopleBetween([$user->id], $from, $to);
    }
}
