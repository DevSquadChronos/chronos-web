<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\ProjectsBuilder;
use App\DTO\Dashboard\AdminDashboardQueryDTO;
use App\Enums\AdminDashboardWidget;
use App\Enums\DashboardScope;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\OptionalProp;

class AdminDashboardWidgets
{
    private const int ONLINE_WINDOW_MINUTES = 15;

    /** @return array<array-key, mixed>|LengthAwarePaginatorContract<int, array<string, mixed>> */
    public function resolve(AdminDashboardWidget $widget, AdminDashboardQueryDTO $query): array | LengthAwarePaginatorContract
    {
        return match ($widget) {
            AdminDashboardWidget::TotalTracked   => $this->totalTracked($query),
            AdminDashboardWidget::DailyAverage   => $this->dailyAverage($query),
            AdminDashboardWidget::ActiveProjects => $this->activeProjects($query),
            AdminDashboardWidget::Screenshots    => $this->screenshots($query),
            AdminDashboardWidget::IdleTime       => $this->idleTime($query),
            AdminDashboardWidget::TeamMembers    => $this->teamMembers($query),
            AdminDashboardWidget::HoursPerDay    => $this->hoursPerDay($query),
            AdminDashboardWidget::TimeByProject  => $this->timeByProject($query),
            AdminDashboardWidget::TeamActivity   => $this->teamActivity($query),
        };
    }

    /**
     * @return array<string, OptionalProp>
     */
    public function onDemand(AdminDashboardQueryDTO $query): array
    {
        return [
            'timeByProjectAll' => Inertia::optional(fn() => $this->timeByProjectAll($query)),
        ];
    }

    /** @return array{hours: float, contributors?: int} */
    public function totalTracked(AdminDashboardQueryDTO $query): array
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
    public function dailyAverage(AdminDashboardQueryDTO $query): array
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
    public function activeProjects(AdminDashboardQueryDTO $query): array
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
    public function screenshots(AdminDashboardQueryDTO $query): array
    {
        return [
            'count' => Screenshot::query()
                ->whereIn('time_entry_id', $this->entriesInRange($query)->select('time_entries.id'))
                ->count(),
        ];
    }

    /**
     * Idle is capped per person at what they tracked, matching the team dashboard and the External API stats.
     *
     * @return array{hours: float, percentage: int}
     */
    public function idleTime(AdminDashboardQueryDTO $query): array
    {
        /** @var Collection<int, int> $trackedByUser */
        $trackedByUser = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('user_id, COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->groupBy('user_id')
            ->pluck('total_seconds', 'user_id')
            ->map(fn(int | string $seconds) => (int) $seconds);

        $idleSamplesByUser = $this->idleSamplesByUser($query);

        $idleSeconds = (int) $trackedByUser
            ->map(fn(int $trackedSeconds, int $userId) => min(
                ($idleSamplesByUser[$userId] ?? 0) * MeasureTrackedTime::ACTIVITY_SAMPLE_SECONDS,
                $trackedSeconds,
            ))
            ->sum();

        $trackedSeconds = (int) $trackedByUser->sum();

        return [
            'hours'      => round($idleSeconds / 3600, 1),
            'percentage' => $trackedSeconds === 0 ? 0 : (int) round($idleSeconds / $trackedSeconds * 100),
        ];
    }

    /** @return array<int, int> */
    private function idleSamplesByUser(AdminDashboardQueryDTO $query): array
    {
        $from   = Carbon::today()->subDays($query->range - 1)->startOfDay();
        $to     = Carbon::today()->endOfDay();
        $format = new Activity()->getDateFormat();

        $tasksIn = fn(array $projectIds) => Task::query()->whereIn('project_id', $projectIds)->select('id');

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->when(
                $query->visibleUserIds !== null,
                fn(Builder $sessions) => $sessions->whereIn('user_id', $query->visibleUserIds ?? [])
            )
            ->when(
                $query->visibleProjectIds !== null,
                fn(Builder $sessions) => $sessions->whereIn('task_id', $tasksIn($query->visibleProjectIds ?? []))
            )
            ->when(
                $query->projectIds,
                fn(Builder $sessions, array $projectIds) => $sessions->whereIn('task_id', $tasksIn($projectIds))
            )
            ->when(
                $query->userId,
                fn(Builder $sessions, int $userId) => $sessions->where('user_id', $userId)
            )
            ->when(
                $query->roleSlugs,
                fn(Builder $sessions, array $roleSlugs) => $sessions->whereIn('user_id', $this->memberIdsForRoles($roleSlugs))
            );

        return Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.mouse_activity_percent', 0)
            ->where('activities.keyboard_activity_percent', 0)
            ->whereNull('activities.meeting_app')
            ->whereBetween('activities.captured_at', [$from->format($format), $to->format($format)])
            ->toBase()
            ->selectRaw('sessions.user_id as user_id, COUNT(*) as samples')
            ->groupBy('sessions.user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->samples])
            ->all();
    }

    /** @return array{count: int, online: int} */
    public function teamMembers(AdminDashboardQueryDTO $query): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        $filteredUserIds = $this->filteredMemberIds($query);

        $count = $filteredUserIds !== null
            ? count($filteredUserIds)
            : $organization->users()->wherePivotNull('deactivated_at')->count();

        $online = TimeEntry::query()
            ->toBase()
            ->when(
                $filteredUserIds !== null,
                fn(QueryBuilder $entries) => $entries->whereIn('user_id', $filteredUserIds ?? [])
            )
            ->where('ended_at', '>=', Carbon::now()->subMinutes(self::ONLINE_WINDOW_MINUTES))
            ->distinct()
            ->count('user_id');

        return ['count' => $count, 'online' => $online];
    }

    /** @return ?array<int, int> */
    private function filteredMemberIds(AdminDashboardQueryDTO $query): ?array
    {
        $ids = $query->visibleUserIds;

        if ($query->roleSlugs) {
            $roleMemberIds = $this->memberIdsForRoles($query->roleSlugs);
            $ids           = $ids === null ? $roleMemberIds : array_intersect($ids, $roleMemberIds);
        }

        if ($query->projectIds) {
            $projectMemberIds = $this->memberIdsForProjects($query->projectIds);
            $ids              = $ids === null ? $projectMemberIds : array_intersect($ids, $projectMemberIds);
        }

        return $ids === null ? null : array_values($ids);
    }

    /**
     * @param array<int, int> $projectIds
     * @return array<int, int>
     */
    private function memberIdsForProjects(array $projectIds): array
    {
        /** @var array<int, int> $ids */
        $ids = DB::table('project_user')
            ->where('organization_id', tenant()?->getTenantKey())
            ->whereIn('project_id', $projectIds)
            ->distinct()
            ->pluck('user_id')
            ->all();

        return $ids;
    }

    /** @return array<int, array{date: string, hours: float}> */
    public function hoursPerDay(AdminDashboardQueryDTO $query): array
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
    public function timeByProject(AdminDashboardQueryDTO $query): array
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
                'label'      => __('Other'),
                'hours'      => round($otherSeconds / 3600, 1),
                'percentage' => (int) round($otherSeconds / $totalSeconds * 100),
            ]);
        }

        return $slices->values()->all();
    }

    /** @return array<int, array{key: string, label: string, hours: float, percentage: int}> */
    public function timeByProjectAll(AdminDashboardQueryDTO $query): array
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
    public function teamActivity(AdminDashboardQueryDTO $query): LengthAwarePaginatorContract
    {
        /** @var Organization $organization */
        $organization = tenant();

        $roles          = $this->distributionRoles($query->roleSlugs);
        $roleSlugByUser = $this->roleSlugByUserId();

        /** @var Collection<int, User> $members */
        $members = $organization->users()
            ->wherePivotNull('deactivated_at')
            ->when(
                $query->visibleUserIds !== null,
                fn(Builder $users) => $users->whereIn('users.id', $query->visibleUserIds ?? [])
            )
            ->when(
                $query->roleSlugs,
                fn(Builder $users, array $roleSlugs) => $users->whereIn('users.id', $this->memberIdsForRoles($roleSlugs))
            )
            ->when(
                $query->userId,
                fn(Builder $users, int $userId) => $users->where('users.id', $userId)
            )
            ->get(['users.id', 'users.name', 'users.avatar', 'users.avatar_path']);

        $secondsByUser = $this->entriesInRange($query)
            ->toBase()
            ->selectRaw('user_id, COALESCE(SUM(tracked_seconds), 0) as total_seconds')
            ->groupBy('user_id')
            ->pluck('total_seconds', 'user_id');

        $rows = $members
            ->map(fn(User $member) => $this->teamActivityRow($member, $roles, $roleSlugByUser, $secondsByUser))
            ->sortBy([['hours', 'desc'], ['name', 'asc'], ['userId', 'asc']])
            ->values();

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

    /**
     * @param ?array<int, string> $roleSlugs
     * @return array<string, string>
     */
    private function distributionRoles(?array $roleSlugs): array
    {
        /** @var array<string, string> $roles */
        $roles = Role::query()
            ->when($roleSlugs, fn(Builder $query, array $slugs) => $query->whereIn('slug', $slugs))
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
            ->where('organization_user.organization_id', $organization->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->pluck('roles.slug', 'organization_user.user_id')
            ->all();

        return $slugs;
    }

    /** @return Collection<int, array{projectId: int, label: string, seconds: int}> */
    private function rankedProjectTotals(AdminDashboardQueryDTO $query): Collection
    {
        /** @var array<int, object{project_id: int|string|null, total_seconds: int|string}> $totals */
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
                'label'     => (string) ($row->project_id === null ? __('PTO') : ($labels[(int) $row->project_id] ?? __('Unknown'))),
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
    private function entriesInRange(AdminDashboardQueryDTO $query): Builder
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
                $query->projectIds,
                fn(Builder $entries, array $projectIds) => $entries->whereIn('project_id', $projectIds)
            )
            ->when(
                $query->userId,
                fn(Builder $entries, int $userId) => $entries->where('user_id', $userId)
            )
            ->when(
                $query->roleSlugs,
                fn(Builder $entries, array $roleSlugs) => $entries->whereIn('user_id', $this->memberIdsForRoles($roleSlugs))
            );
    }

    /**
     * @param array<int, string> $roleSlugs
     * @return array<int, int>
     */
    private function memberIdsForRoles(array $roleSlugs): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, int> $ids */
        $ids = $organization->users()->wherePivotIn('role_id', $organization->roles()->whereIn('slug', $roleSlugs)->pluck('id'))->pluck('users.id')->all();

        return $ids;
    }
}
