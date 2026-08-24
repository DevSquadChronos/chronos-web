<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    use ResolvesCurrentOrganization;

    public function viewAny(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function create(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function view(User $user, Project $project): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function update(User $user, Project $project): bool
    {
        return !$project->isArchived()
            && $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function addMembers(User $user, Project $project): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function manageTasks(User $user, Project $project): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function manageIntegrations(User $user, Project $project): bool
    {
        return !$project->isArchived()
            && $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function archive(User $user, Project $project): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function restore(User $user, Project $project): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }
}
