<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardVisibilityDTO;
use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\ProjectUser;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class ResolveDashboardVisibility
{
    /**
     * @param bool $ownTimeOnly Limits the actor to their own time whatever their role (for callers that check dashboard permissions themselves).
     */
    public function handle(Organization $organization, User $actor, bool $ownTimeOnly = false): DashboardVisibilityDTO
    {
        $scope = $ownTimeOnly ? DashboardScope::Self : $this->scopeFor($organization, $actor);

        if ($scope === DashboardScope::Organization) {
            return DashboardVisibilityDTO::full();
        }

        $projectIds = $actor->visibleProjectsIn($organization);

        if ($scope === DashboardScope::Projects) {
            $projectMemberIds = ProjectUser::query()
                ->where('organization_id', $organization->id)
                ->whereIn('project_id', $projectIds)
                ->distinct()
                ->pluck('user_id')
                ->all();

            $userIds = array_values(array_unique([...$projectMemberIds, $actor->id]));

            return DashboardVisibilityDTO::manager($projectIds, $userIds);
        }

        return DashboardVisibilityDTO::member(
            $this->projectsVisibleToMember($actor, $projectIds),
            [$actor->id],
        );
    }

    /**
     * Access follows the "View team dashboard" permission. With it, the Owner and Workspace Admins see the whole
     * organization and every other role, custom roles included, sees the projects they are part of.
     */
    public function scopeFor(Organization $organization, User $actor): DashboardScope
    {
        if (!$actor->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamDashboard)) {
            return DashboardScope::Self;
        }

        return in_array($actor->organizationRoleSlug($organization), [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)
            ? DashboardScope::Organization
            : DashboardScope::Projects;
    }

    /**
     * @param array<int, int> $memberProjectIds
     *
     * @return array<int, int>
     */
    private function projectsVisibleToMember(User $actor, array $memberProjectIds): array
    {
        /** @var array<int, int> $trackedProjectIds */
        $trackedProjectIds = TimeEntry::query()
            ->where('user_id', $actor->id)
            ->distinct()
            ->pluck('project_id')
            ->all();

        return array_values(array_unique([...$memberProjectIds, ...$trackedProjectIds]));
    }
}
