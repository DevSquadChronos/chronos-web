<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\OrganizationUser;

class ResolveRoleSlugByUserId
{
    /** @return array<int, string> */
    public function handle(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, string> */
        return OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->pluck('roles.slug', 'organization_user.user_id')
            ->all();
    }
}
