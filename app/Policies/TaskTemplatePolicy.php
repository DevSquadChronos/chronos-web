<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\User;

class TaskTemplatePolicy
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
}
