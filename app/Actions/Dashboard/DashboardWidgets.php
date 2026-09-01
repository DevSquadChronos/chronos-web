<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\DashboardQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\OptionalProp;

class DashboardWidgets
{
    public const array SLOTS = [
        'totalTracked',
        'dailyAverage',
        'activeProjects',
        'screenshots',
        'hoursPerDay',
        'timeByProject',
        'timeByRole',
    ];

    /** @return array<string, DeferProp> */
    public function deferred(DashboardQuery $query): array
    {
        return [
            'totalTracked'   => Inertia::defer(fn() => $this->totalTracked($query), 'totalTracked', true),
            'dailyAverage'   => Inertia::defer(fn() => $this->dailyAverage($query), 'dailyAverage', true),
            'activeProjects' => Inertia::defer(fn() => $this->activeProjects($query), 'activeProjects', true),
            'screenshots'    => Inertia::defer(fn() => $this->screenshots($query), 'screenshots', true),
            'hoursPerDay'    => Inertia::defer(fn() => $this->hoursPerDay($query), 'hoursPerDay', true),
            'timeByProject'  => Inertia::defer(fn() => $this->timeByProject($query), 'timeByProject', true),
            'timeByRole'     => Inertia::defer(fn() => $this->timeByRole($query), 'timeByRole', true),
        ];
    }

    /**
     * @return array<string, OptionalProp>
     */
    public function onDemand(DashboardQuery $query): array
    {
        return [
            'timeByProjectAll' => Inertia::optional(fn() => $this->timeByProjectAll($query)),
        ];
    }

    /** @return array{hours: float, contributors: int} */
    public function totalTracked(DashboardQuery $query): array
    {
        /** @var object{total_seconds: int|string|null, contributors: int|string}|null $totals */
        $totals = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->selectRaw('COUNT(DISTINCT CASE WHEN tracked_seconds > 0 THEN user_id END) as contributors')
            ->first();

        return [
            'hours'        => round(((int) ($totals->total_seconds ?? 0)) / 3600, 1),
            'contributors' => (int) ($totals->contributors ?? 0),
        ];
    }

    /** @return array{hours: float} */
    public function dailyAverage(DashboardQuery $query): array
    {
        /** @var object{total_seconds: int|string|null, active_days: int|string}|null $totals */
        $totals = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->selectRaw('COUNT(DISTINCT CASE WHEN tracked_seconds > 0 THEN DATE(started_at) END) as active_days')
            ->first();

        $activeDays = (int) ($totals->active_days ?? 0);

        if ($activeDays === 0) {
            return ['hours' => 0.0];
        }

        $seconds = (int) ($totals->total_seconds ?? 0);

        return ['hours' => round($seconds / 3600 / $activeDays, 1)];
    }

    /** @return array{active: int, total: int} */
    public function activeProjects(DashboardQuery $query): array
    {
        /** @var object{active: int|string|null}|null $counts */
        $counts = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('COUNT(DISTINCT CASE WHEN tracked_seconds > 0 THEN project_id END) as active')
            ->first();

        return [
            'active' => (int) ($counts->active ?? 0),
            'total'  => Project::query()->active()->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function screenshots(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<int, array{date: string, hours: float}> */
    public function hoursPerDay(DashboardQuery $query): array
    {
        $from = Carbon::today()->subDays($query->range - 1)->startOfDay();

        /** @var array<string, int|string> $totalsByDay */
        $totalsByDay = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('DATE(started_at) as day')
            ->selectRaw('COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->groupBy('day')
            ->pluck('total_seconds', 'day')
            ->all();

        return collect(range(0, $query->range - 1))
            ->map(function (int $daysAgo) use ($from, $totalsByDay) {
                $day = $from->copy()->addDays($daysAgo)->toDateString();

                return [
                    'date'  => $day,
                    'hours' => round(((int) ($totalsByDay[$day] ?? 0)) / 3600, 1),
                ];
            })
            ->all();
    }

    /** @return array<int, array{key: string, label: string, hours: float, percentage: int}> */
    public function timeByProject(DashboardQuery $query): array
    {
        $ranked = $this->rankedProjectTotals($query);

        if ($ranked->isEmpty()) {
            return [];
        }

        $totalSeconds = $ranked->sum('seconds');

        $slices = $ranked->take(5)->map(
            fn(array $project) => $this->toSlice($project['projectId'], $project['label'], $project['seconds'], $totalSeconds)
        );

        $otherSeconds = $ranked->slice(5)->sum('seconds');

        if ($otherSeconds > 0) {
            $slices->push([
                'key'        => 'other',
                'label'      => 'Other',
                'hours'      => round($otherSeconds / 3600, 1),
                'percentage' => (int) round($otherSeconds / $totalSeconds * 100),
            ]);
        }

        return $slices->values()->all();
    }

    /** @return array<int, array{key: string, label: string, hours: float, percentage: int}> */
    public function timeByProjectAll(DashboardQuery $query): array
    {
        $ranked = $this->rankedProjectTotals($query);

        if ($ranked->isEmpty()) {
            return [];
        }

        $totalSeconds = $ranked->sum('seconds');

        return $ranked
            ->map(
                fn(array $project) => $this->toSlice($project['projectId'], $project['label'], $project['seconds'], $totalSeconds)
            )
            ->all();
    }

    /** @return array<int, mixed> */
    public function timeByRole(DashboardQuery $query): array
    {
        return [];
    }

    /** @return Collection<int, array{projectId: int, label: string, seconds: int}> */
    private function rankedProjectTotals(DashboardQuery $query): Collection
    {
        /** @var array<int, object{project_id: int|string, total_seconds: int|string}> $totals */
        $totals = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('project_id')
            ->selectRaw('COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->groupBy('project_id')
            ->havingRaw('SUM(tracked_seconds) > 0')
            ->get()
            ->all();

        if ($totals === []) {
            return collect();
        }

        $projectIds = collect($totals)->pluck('project_id');

        /** @var array<int, string> $labels */
        $labels = Project::query()->whereIn('id', $projectIds)->pluck('name', 'id')->all();

        return collect($totals)
            ->map(fn($row) => [
                'projectId' => (int) $row->project_id,
                'label'     => $labels[(int) $row->project_id] ?? 'Unknown',
                'seconds'   => (int) $row->total_seconds,
            ])
            ->sort(fn($a, $b) => $b['seconds'] <=> $a['seconds'] ?: $a['label'] <=> $b['label'])
            ->values();
    }

    /** @return array{key: string, label: string, hours: float, percentage: int} */
    private function toSlice(int $projectId, string $label, int $seconds, int $totalSeconds): array
    {
        return [
            'key'        => (string) $projectId,
            'label'      => $label,
            'hours'      => round($seconds / 3600, 1),
            'percentage' => (int) round($seconds / $totalSeconds * 100),
        ];
    }

    /** @return Builder<TimeEntry> */
    private function entriesInRange(DashboardQuery $query): Builder
    {
        $from = Carbon::today()->subDays($query->range - 1)->startOfDay();
        $to   = Carbon::today()->endOfDay();

        return TimeEntry::query()
            ->startedBetween($from, $to)
            ->when(
                $query->projectId,
                fn(Builder $entries, int $projectId) => $entries->where('project_id', $projectId)
            )
            ->when(
                $query->userId,
                fn(Builder $entries, int $userId) => $entries->where('user_id', $userId)
            )
            ->when(
                $query->roleSlug,
                fn(Builder $entries, string $roleSlug) => $entries->whereIn('user_id', $this->memberIdsForRole($roleSlug))
            );
    }

    /** @return array<int, int> */
    private function memberIdsForRole(string $roleSlug): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, int> $ids */
        $ids = $organization->users()->wherePivot('role', $roleSlug)->pluck('users.id')->all();

        return $ids;
    }
}
