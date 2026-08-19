<?php

declare(strict_types = 1);

namespace App\Concerns;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;

trait ResolvesCurrentOrganization
{
    protected function currentOrganization(): ?Organization
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        return $organization;
    }

    protected function hasCurrentOrganizationPermission(User $user, OrganizationPermission $permission): bool
    {
        $organization = $this->currentOrganization();

        return $organization !== null
            && $user->hasOrganizationPermission($organization, $permission);
    }
}
