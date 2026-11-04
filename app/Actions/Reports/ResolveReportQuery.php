<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\ResolveDashboardFilters;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;

class ResolveReportQuery
{
    public function __construct(
        private readonly ResolveDashboardVisibility $resolveDashboardVisibility,
        private readonly ResolveDashboardFilters $resolveDashboardFilters,
        private readonly BuildDashboardFilterOptions $buildDashboardFilterOptions,
    ) {}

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
            $this->peopleWhoTracked($visibility->userIds, $projects, $window),
            $roles,
        );
        $people = $this->resolveDashboardFilters->people($requestedPersonIds, $offeredIds, $organization);

        return new ReportQueryDTO(
            window: $window,
            tab: $tab,
            scope: $visibility->scope,
            peopleIds: $people,
            projectIds: $projects,
            roleSlugs: $roles,
            selectedPeopleIds: array_values(array_intersect($people, $requestedPersonIds)),
            offeredPeopleIds: $offeredIds,
            visibleProjectIds: $visibility->projectIds,
            visiblePeopleIds: $visibility->userIds,
        );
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
        if ($projectIds === null) {
            return $visibleUserIds;
        }

        return TimeEntry::query()
            ->startedBetween($window->from, $window->to)
            ->whereIn('project_id', $projectIds)
            ->when($visibleUserIds !== null, fn($query) => $query->whereIn('user_id', $visibleUserIds ?? []))
            ->distinct()
            ->pluck('user_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }
}
