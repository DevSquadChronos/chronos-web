<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\TaskTemplate;
use App\Models\User;

class TaskTemplatePolicy
{
    use ResolvesCurrentOrganization;

    public function viewAny(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function view(User $user, TaskTemplate $taskTemplate): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function create(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function update(User $user, TaskTemplate $taskTemplate): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }

    public function delete(User $user, TaskTemplate $taskTemplate): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }
}
