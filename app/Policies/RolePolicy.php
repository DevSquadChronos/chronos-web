<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageRoles);
    }

    public function create(User $user): bool
    {
        return $user->hasOrganizationPermission($this->organization(), OrganizationPermission::ManageRoles);
    }

    private function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $organization;
    }
}
