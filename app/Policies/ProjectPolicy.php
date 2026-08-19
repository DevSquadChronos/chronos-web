<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageProjects);
    }

    public function create(User $user): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageProjects);
    }

    public function view(User $user, Project $project): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageProjects);
    }

    public function update(User $user, Project $project): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageProjects);
    }

    public function archive(User $user, Project $project): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageProjects);
    }

    private function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $organization;
    }
}
