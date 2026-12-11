<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class RolePolicy
{
    use ResolvesCurrentOrganization;

    public function viewAny(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageRoles);
    }

    public function create(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageRoles);
    }

    public function update(User $user, Role $role): bool
    {
        if ($role->slug === DefaultOrganizationRoles::OWNER) {
            return false;
        }

        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageRoles);
    }

    public function delete(User $user, Role $role): bool
    {
        if (in_array($role->slug, DefaultOrganizationRoles::builtIn(), true)) {
            return false;
        }

        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageRoles);
    }
}
