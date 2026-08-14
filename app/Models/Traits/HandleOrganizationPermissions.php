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
    /** @var array<int, HasOrganizationPermissions|null> */
    private array $organizationRoleCache = [];

    public function organizationRole(Organization $organization): ?HasOrganizationPermissions
    {
        if (array_key_exists($organization->id, $this->organizationRoleCache)) {
            return $this->organizationRoleCache[$organization->id];
        }

        /** @var Organization|null $membership */
        $membership = $this->organizations()->whereKey($organization)->first();

        $roleKey = $membership?->pivot->role;

        if ($roleKey === null) {
            return $this->organizationRoleCache[$organization->id] = null;
        }

        if ($roleKey === OrganizationRole::Owner->value) {
            return $this->organizationRoleCache[$organization->id] = OrganizationRole::Owner;
        }

        return $this->organizationRoleCache[$organization->id] = $organization->run(
            fn() => Role::with('rolePermissions')->where('slug', $roleKey)->first()
        );
    }

    public function hasOrganizationPermission(Organization $organization, OrganizationPermission $permission): bool
    {
        return $this->organizationRole($organization)?->hasPermission($permission) ?? false;
    }
}
