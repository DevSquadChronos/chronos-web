<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;
use App\Policies\Concerns\AuthorizesMemberManagement;
use App\Support\DefaultOrganizationRoles;

class OrganizationPolicy
{
    use AuthorizesMemberManagement;

    public function view(User $user, Organization $organization): bool
    {
        return $user->isMemberOf($organization);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageOrganization);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->isOwnerOf($organization);
    }

    public function transferOwnership(User $user, Organization $organization): bool
    {
        return $user->isOwnerOf($organization);
    }

    public function updateMonitoring(User $user, Organization $organization): bool
    {
        return $user->isOwnerOf($organization)
            || $user->hasOrganizationPermission($organization, OrganizationPermission::ManageOrganization);
    }

    public function manageIntegrations(User $user, Organization $organization): bool
    {
        return $this->isOwnerOrAdmin($user, $organization);
    }

    public function manageFeatures(User $user, Organization $organization): bool
    {
        return $this->isOwnerOrAdmin($user, $organization);
    }

    public function manageAllowedDomains(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }

    public function viewCompanyInsights(User $user, Organization $organization): bool
    {
        return $this->viewReports($user, $organization);
    }

    public function manageWorkHours(User $user, Organization $organization): bool
    {
        return $user->isOwnerOf($organization);
    }

    public function viewTeamDashboard(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamDashboard);
    }

    public function viewUserDashboard(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard);
    }

    public function viewReports(User $user, Organization $organization): bool
    {
        return app(ResolveDashboardVisibility::class)->scopeFor($organization, $user) !== DashboardScope::Self;
    }

    private function isOwnerOrAdmin(User $user, Organization $organization): bool
    {
        return in_array(
            $user->organizationRole($organization)?->slug,
            [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN],
            true
        );
    }
}
