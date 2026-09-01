<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\ProjectsBuilder;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Support\DashboardQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Inertia\DeferProp;
use Inertia\Inertia;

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
            'total'  => Project::query()
                ->active()
                ->when(
                    $query->visibleProjectIds !== null,
                    fn(ProjectsBuilder $projects) => $projects->whereIn('id', $query->visibleProjectIds ?? [])
                )
                ->count(),
        ];
    }

    /** @return array{count: int} */
    public function screenshots(DashboardQuery $query): array
    {
        return [
            'count' => Screenshot::query()
                ->whereIn('time_entry_id', $this->entriesInRange($query)->select('time_entries.id'))
                ->count(),
        ];
    }

    /** @return array<int, mixed> */
    public function hoursPerDay(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function timeByProject(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function timeByRole(DashboardQuery $query): array
    {
        return [];
    }

    /** @return Builder<TimeEntry> */
    private function entriesInRange(DashboardQuery $query): Builder
    {
        $from = Carbon::today()->subDays($query->range - 1)->startOfDay();
        $to   = Carbon::today()->endOfDay();

        return TimeEntry::query()
            ->startedBetween($from, $to)
            ->when(
                $query->visibleProjectIds !== null,
                fn(Builder $entries) => $entries->whereIn('project_id', $query->visibleProjectIds ?? [])
            )
            ->when(
                $query->visibleUserIds !== null,
                fn(Builder $entries) => $entries->whereIn('user_id', $query->visibleUserIds ?? [])
            )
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
