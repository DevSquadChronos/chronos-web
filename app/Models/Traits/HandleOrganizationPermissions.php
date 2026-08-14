<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
use App\Models\Organization;

trait HandleOrganizationPermissions
{
    public function organizationRole(Organization $organization): ?OrganizationRole
    {
        /** @var Organization|null $membership */
        $membership = $this->organizations()->whereKey($organization)->first();

        return $membership?->pivot->role;
    }

    public function hasOrganizationPermission(Organization $organization, OrganizationPermission $permission): bool
    {
        return $this->organizationRole($organization)?->hasPermission($permission) ?? false;
    }
}
