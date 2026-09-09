<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\ProjectsBuilder;
use App\DTO\Dashboard\DashboardQueryDTO;
use App\Enums\DashboardScope;
use App\Enums\DashboardWidget;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\OptionalProp;

class DashboardWidgets
{
    /**
     * A member counts as "online now" if their most recent tracked session ended within this
     * window. There is no real-time presence channel in this app (time entries are only written
     * once a tracking session completes), so this is a recent-activity proxy rather than true
     * live presence — see spec Clarifications, 2026-09-08.
     */
    private const int ONLINE_WINDOW_MINUTES = 15;

    /** @return array<array-key, mixed>|LengthAwarePaginatorContract<int, array<string, mixed>> */
    public function resolve(DashboardWidget $widget, DashboardQueryDTO $query): array | LengthAwarePaginatorContract
    {
        return match ($widget) {
            DashboardWidget::TotalTracked   => $this->totalTracked($query),
            DashboardWidget::DailyAverage   => $this->dailyAverage($query),
            DashboardWidget::ActiveProjects => $this->activeProjects($query),
            DashboardWidget::Screenshots    => $this->screenshots($query),
            DashboardWidget::TeamMembers    => $this->teamMembers($query),
            DashboardWidget::HoursPerDay    => $this->hoursPerDay($query),
            DashboardWidget::TimeByProject  => $this->timeByProject($query),
            DashboardWidget::TeamActivity   => $this->teamActivity($query),
        };
    }

    /**
     * @return array<string, OptionalProp>
     */
    public function onDemand(DashboardQueryDTO $query): array
    {
        return [
            'timeByProjectAll' => Inertia::optional(fn() => $this->timeByProjectAll($query)),
        ];
    }

    /** @return array{hours: float, contributors?: int} */
    public function totalTracked(DashboardQueryDTO $query): array
    {
        $countsContributors = $query->scope !== DashboardScope::Self;

        /** @var object{total_seconds: int|string|null, contributors?: int|string}|null $totals */
        $totals = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->when(
                $countsContributors,
                fn(QueryBuilder $builder) => $builder->selectRaw('COUNT(DISTINCT CASE WHEN tracked_seconds > 0 THEN user_id END) as contributors')
            )
            ->first();

        $hours = round(((int) ($totals->total_seconds ?? 0)) / 3600, 1);

        if (!$countsContributors) {
            return ['hours' => $hours];
        }

        return ['hours' => $hours, 'contributors' => (int) ($totals->contributors ?? 0)];
    }

    /** @return array{hours: float} */
    public function dailyAverage(DashboardQueryDTO $query): array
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
    public function activeProjects(DashboardQueryDTO $query): array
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
    public function screenshots(DashboardQueryDTO $query): array
    {
        return [
            'count' => Screenshot::query()
                ->whereIn('time_entry_id', $this->entriesInRange($query)->select('time_entries.id'))
                ->count(),
        ];
    }

    /** @return array{count: int, online: int} */
    public function teamMembers(DashboardQueryDTO $query): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        $count = $query->visibleUserIds !== null
            ? count($query->visibleUserIds)
            : $organization->users()->wherePivotNull('deactivated_at')->count();

        $online = TimeEntry::query()
            ->toBase()
            ->when(
                $query->visibleUserIds !== null,
                fn(QueryBuilder $entries) => $entries->whereIn('user_id', $query->visibleUserIds ?? [])
            )
            ->where('ended_at', '>=', Carbon::now()->subMinutes(self::ONLINE_WINDOW_MINUTES))
            ->distinct()
            ->count('user_id');

        return ['count' => $count, 'online' => $online];
    }

    /** @return array<int, array{date: string, hours: float}> */
    public function hoursPerDay(DashboardQueryDTO $query): array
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
    public function timeByProject(DashboardQueryDTO $query): array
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
    public function timeByProjectAll(DashboardQueryDTO $query): array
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

    private const int TEAM_ACTIVITY_PER_PAGE = 10;

    private const string TEAM_ACTIVITY_PAGE_NAME = 'teamActivityPage';

    /** @return LengthAwarePaginatorContract<int, array<string, mixed>> */
    public function teamActivity(DashboardQueryDTO $query): LengthAwarePaginatorContract
    {
        /** @var Organization $organization */
        $organization = tenant();

        $roleNames      = $this->distributionRoles(null);
        $roleSlugByUser = $this->roleSlugByUserId();

        /** @var Collection<int, User> $members */
        $members = $organization->users()
            ->wherePivotNull('deactivated_at')
            ->when(
                $query->visibleUserIds !== null,
                fn(Builder $users) => $users->whereIn('users.id', $query->visibleUserIds ?? [])
            )
            ->when(
                $query->roleSlug,
                fn(Builder $users, string $slug) => $users->whereIn('users.id', $this->memberIdsForRole($slug))
            )
            ->when(
                $query->userId,
                fn(Builder $users, int $userId) => $users->where('users.id', $userId)
            )
            ->get(['users.id', 'users.name', 'users.avatar']);

        $secondsByUser = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('user_id, COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->groupBy('user_id')
            ->pluck('total_seconds', 'user_id');

        $rows = $members
            ->map(fn(User $member) => $this->teamActivityRow($member, $roleNames, $roleSlugByUser, $secondsByUser))
            ->sortBy([['hours', 'desc'], ['name', 'asc']])
            ->values();

        // Sorting depends on hours aggregated separately from the member query above,
        // so the roster can't be paginated at the database level — it's sliced here
        // once the full, sorted roster is in memory.
        $page = LengthAwarePaginator::resolveCurrentPage(self::TEAM_ACTIVITY_PAGE_NAME);

        return new LengthAwarePaginator(
            $rows->forPage($page, self::TEAM_ACTIVITY_PER_PAGE)->values(),
            $rows->count(),
            self::TEAM_ACTIVITY_PER_PAGE,
            $page,
            ['pageName' => self::TEAM_ACTIVITY_PAGE_NAME],
        );
    }

    /**
     * @param array<string, string> $roleNames
     * @param array<int, string> $roleSlugByUser
     * @param Collection<int, int|string> $secondsByUser
     *
     * @return array<string, mixed>
     */
    private function teamActivityRow(User $member, array $roleNames, array $roleSlugByUser, Collection $secondsByUser): array
    {
        return [
            'userId' => $member->id,
            'name'   => $member->name,
            'avatar' => $member->avatar,
            'role'   => $roleNames[$roleSlugByUser[$member->id] ?? ''] ?? '',
            'hours'  => round(((int) ($secondsByUser[$member->id] ?? 0)) / 3600, 1),
        ];
    }

    /** @return array<string, string> */
    private function distributionRoles(?string $roleSlug): array
    {
        /** @var array<string, string> $roles */
        $roles = Role::query()
            ->whereNot('slug', DefaultOrganizationRoles::CUSTOM)
            ->when($roleSlug, fn(Builder $query, string $slug) => $query->where('slug', $slug))
            ->pluck('name', 'slug')
            ->all();

        return $roles;
    }

    /** @return array<int, string> */
    private function roleSlugByUserId(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, string> $slugs */
        $slugs = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->pluck('role', 'user_id')
            ->all();

        return $slugs;
    }

    /** @return Collection<int, array{projectId: int, label: string, seconds: int}> */
    private function rankedProjectTotals(DashboardQueryDTO $query): Collection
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
    private function entriesInRange(DashboardQueryDTO $query): Builder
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
