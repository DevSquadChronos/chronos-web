<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\Enums\DashboardScope;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ResolveTeamDashboardQuery
{
    public function __construct(
        private readonly ResolveDashboardVisibility $resolveDashboardVisibility,
        private readonly ResolveDashboardFilters $resolveDashboardFilters,
        private readonly BuildDashboardFilterOptions $buildDashboardFilterOptions,
        private readonly ResolveVisibleMembers $resolveVisibleMembers,
    ) {}

    /**
     * @param array<int, int> $requestedProjectIds
     * @param array<int, string> $requestedRoleSlugs
     * @param array<int, int> $requestedPeopleIds
     * @param bool $ownTimeOnly Limits the viewer to their own time whatever their role.
     */
    public function handle(
        Organization $organization,
        User $viewer,
        DashboardWindowDTO $window,
        array $requestedProjectIds,
        array $requestedRoleSlugs,
        array $requestedPeopleIds,
        bool $ownTimeOnly = false,
    ): TeamDashboardQueryDTO {
        $visibility = $this->resolveDashboardVisibility->handle($organization, $viewer, $ownTimeOnly);

        $projects   = $this->resolveDashboardFilters->projects($requestedProjectIds, $visibility->projectIds);
        $roles      = $this->resolveDashboardFilters->roles($requestedRoleSlugs, canFilterByRole: true);
        $offeredIds = $this->buildDashboardFilterOptions->roleVisibleIds(
            $organization,
            $this->buildDashboardFilterOptions->personVisibleIds($visibility->userIds, $projects),
            $roles,
        );
        $people = $this->resolveDashboardFilters->people($requestedPeopleIds, $offeredIds, $organization);

        return new TeamDashboardQueryDTO(
            window: $window,
            scope: $visibility->scope,
            peopleIds: $people,
            timeProjectIds: $projects ?? ($visibility->scope === DashboardScope::Self ? null : $visibility->projectIds),
            screencastPeopleIds: $this->screencastPeopleIds($organization, $viewer, $people),
            projectIds: $projects,
            roleSlugs: $roles,
            selectedPeopleIds: array_values(array_intersect($people, $requestedPeopleIds)),
            offeredPeopleIds: $offeredIds,
            visibleProjectIds: $visibility->projectIds,
        );
    }

    /**
     * @param array<int, int> $people
     * @return ?array<int, int>
     */
    private function screencastPeopleIds(Organization $organization, User $viewer, array $people): ?array
    {
        if (!$viewer->can('viewTeam', Screenshot::class)) {
            return null;
        }

        $visibleMembers = $this->resolveVisibleMembers->handle($organization, $viewer);

        if (!$visibleMembers instanceof Collection) {
            return null;
        }

        return array_values(array_intersect($people, [...$visibleMembers->modelKeys(), $viewer->id]));
    }
}
