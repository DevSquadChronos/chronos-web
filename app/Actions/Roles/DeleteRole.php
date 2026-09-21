<?php

declare(strict_types = 1);

namespace App\Actions\Roles;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

class DeleteRole
{
    public function handle(Organization $organization, Role $role): void
    {
        OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('role', $role->slug)
            ->update(['role' => DefaultOrganizationRoles::MEMBER]);

        $role->delete();
    }
}
