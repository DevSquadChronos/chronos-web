<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\ResolveDashboardFilters;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class ResolveReportQuery
{
    public function __construct(
        private readonly ResolveDashboardVisibility $resolveDashboardVisibility,
        private readonly ResolveDashboardFilters $resolveDashboardFilters,
        private readonly BuildDashboardFilterOptions $buildDashboardFilterOptions,
        private readonly ResolveReportWindow $resolveReportWindow,
    ) {}

    /** Builds the report window from the request and resolves the query for the viewer; the tab defaults to the requested one. */
    public function forRequest(Organization $organization, ReportsRequest $request, ?ReportTab $tab = null): ReportQueryDTO
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return $this->handle(
            $organization,
            $viewer,
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            $tab ?? $request->tab(),
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }

    /**
     * @param array<int, string> $requestedTeamSlugs
     * @param array<int, int> $requestedPersonIds
     * @param array<int, int> $requestedProjectIds
     */
    public function handle(
        Organization $organization,
        User $viewer,
        DashboardWindowDTO $window,
        ReportTab $tab,
        array $requestedTeamSlugs,
        array $requestedPersonIds,
        array $requestedProjectIds,
    ): ReportQueryDTO {
        $visibility = $this->resolveDashboardVisibility->handle($organization, $viewer);

        $projects   = $this->resolveDashboardFilters->projects($requestedProjectIds, $visibility->projectIds);
        $roles      = $this->resolveDashboardFilters->roles($requestedTeamSlugs, canFilterByRole: true);
        $offeredIds = $this->buildDashboardFilterOptions->roleVisibleIds(
            $organization,
            $tab === ReportTab::Today
                ? $this->projectMembers($visibility->userIds, $projects)
                : $this->peopleWhoTracked($visibility->userIds, $projects, $window),
            $roles,
        );

        $selectedIds = $this->selectedPeople($organization, $visibility->userIds, $roles, $requestedPersonIds);
        $people      = $selectedIds === []
            ? $this->resolveDashboardFilters->people([], $offeredIds, $organization)
            : array_values(array_filter($selectedIds, fn(int $id) => is_null($offeredIds) || in_array($id, $offeredIds, true)));

        return new ReportQueryDTO(
            window: $window,
            tab: $tab,
            scope: $visibility->scope,
            peopleIds: $people,
            projectIds: $projects,
            roleSlugs: $roles,
            selectedPeopleIds: $selectedIds,
            offeredPeopleIds: $offeredIds,
            visibleProjectIds: $visibility->projectIds,
            visiblePeopleIds: $visibility->userIds,
        );
    }

    /**
     * Requested people the viewer may see and who pass the team filter. The project filter is not applied here, so a
     * selected person stays selected when a project they did not track time on is picked; they then match no one.
     *
     * @param ?array<int, int> $visibleUserIds
     * @param ?array<int, string> $roles
     * @param array<int, int> $requestedPersonIds
     * @return array<int, int>
     */
    private function selectedPeople(Organization $organization, ?array $visibleUserIds, ?array $roles, array $requestedPersonIds): array
    {
        if ($requestedPersonIds === []) {
            return [];
        }

        $selectable = $this->buildDashboardFilterOptions->roleVisibleIds($organization, $visibleUserIds, $roles);
        $resolved   = $this->resolveDashboardFilters->people($requestedPersonIds, $selectable, $organization);

        return array_values(array_intersect($resolved, $requestedPersonIds));
    }

    /**
     * People with time tracked on the selected projects inside the window, limited to the viewer's visible people.
     *
     * @param ?array<int, int> $visibleUserIds
     * @param ?array<int, int> $projectIds
     * @return ?array<int, int>
     */
    private function peopleWhoTracked(?array $visibleUserIds, ?array $projectIds, DashboardWindowDTO $window): ?array
    {
        if (is_null($projectIds)) {
            return $visibleUserIds;
        }

        return TimeEntry::query()
            ->startedBetween($window->from, $window->to)
            ->whereIn('project_id', $projectIds)
            ->when(!is_null($visibleUserIds), fn(Builder $query) => $query->whereIn('user_id', $visibleUserIds ?? []))
            ->distinct()
            ->pluck('user_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }

    /**
     * Current members of the selected projects, limited to the viewer's visible people. Today is a snapshot of the
     * current day, so it lists who belongs to the project now rather than who tracked time in a past window.
     *
     * @param ?array<int, int> $visibleUserIds
     * @param ?array<int, int> $projectIds
     * @return ?array<int, int>
     */
    private function projectMembers(?array $visibleUserIds, ?array $projectIds): ?array
    {
        if (is_null($projectIds)) {
            return $visibleUserIds;
        }

        return DB::table('project_user')
            ->whereIn('project_id', $projectIds)
            ->when(!is_null($visibleUserIds), fn(QueryBuilder $query) => $query->whereIn('user_id', $visibleUserIds ?? []))
            ->distinct()
            ->pluck('user_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }
}
