<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Contracts\HasOrganizationPermissions;
use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Role;

trait HandleOrganizationPermissions
{
    public function organizationRole(Organization $organization): ?HasOrganizationPermissions
    {
        /** @var Organization|null $membership */
        $membership = $this->organizations()->whereKey($organization)->first();

        $roleKey = $membership?->pivot->role;

        if ($roleKey === null) {
            return null;
        }

        if ($roleKey === OrganizationRole::Owner->value) {
            return OrganizationRole::Owner;
        }

        return $organization->run(
            fn() => Role::with('rolePermissions')->where('slug', $roleKey)->first()
        );
    }

    public function hasOrganizationPermission(Organization $organization, OrganizationPermission $permission): bool
    {
        return $this->organizationRole($organization)?->hasPermission($permission) ?? false;
    }
}
