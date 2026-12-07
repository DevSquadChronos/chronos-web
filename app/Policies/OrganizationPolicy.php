<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->isMemberOf($organization);
    }

    public function create(User $user): bool
    {
        return false;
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
        return in_array(
            $user->organizationRole($organization)?->slug,
            [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN],
            true
        );
    }

    public function manageFeatures(User $user, Organization $organization): bool
    {
        return in_array(
            $user->organizationRole($organization)?->slug,
            [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN],
            true
        );
    }

    public function restore(User $user, Organization $organization): bool
    {
        return false;
    }

    public function forceDelete(User $user, Organization $organization): bool
    {
        return false;
    }

    public function inviteMember(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }

    public function viewMemberDetail(User $user, Organization $organization, OrganizationUser $membership): bool
    {
        if ($membership->organization_id !== $organization->id) {
            return false;
        }

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles);
    }

    public function updateMemberRole(User $user, Organization $organization, OrganizationUser $membership): bool
    {
        if ($membership->organization_id !== $organization->id) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return false;
        }

        if ($membership->hasRole(DefaultOrganizationRoles::OWNER)) {
            return false;
        }

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles);
    }

    public function updateMemberReportsTo(User $user, Organization $organization, OrganizationUser $membership): bool
    {
        if ($membership->organization_id !== $organization->id) {
            return false;
        }

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles);
    }

    public function deactivateMember(User $user, Organization $organization, OrganizationUser $membership): bool
    {
        return $this->manageMembership($user, $organization, $membership);
    }

    public function reactivateMember(User $user, Organization $organization, OrganizationUser $membership): bool
    {
        return $this->manageMembership($user, $organization, $membership);
    }

    public function removeMember(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }

    public function manageAllowedDomains(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }

    public function viewMembers(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }

    public function viewAdminDashboard(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, OrganizationPermission::ViewAdminDashboard);
    }

    public function viewCompanyInsights(User $user, Organization $organization): bool
    {
        return $user->isOwnerOf($organization)
            || $user->organizationRoleSlug($organization) === DefaultOrganizationRoles::MANAGER;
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

    private function manageMembership(User $user, Organization $organization, OrganizationUser $membership): bool
    {
        if ($membership->organization_id !== $organization->id) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return false;
        }

        if ($membership->hasRole(DefaultOrganizationRoles::OWNER)) {
            return false;
        }

        return $user->hasOrganizationPermission($organization, OrganizationPermission::DeactivateMembers)
            && $user->outranksRole($organization, $membership->role);
    }
}
