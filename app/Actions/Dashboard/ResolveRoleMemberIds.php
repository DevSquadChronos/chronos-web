<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;

class ResolveRoleMemberIds
{
    /**
     * @param array<int, string> $roleSlugs
     * @return array<int, int>
     */
    public function handle(array $roleSlugs): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, int> */
        return $organization->users()->wherePivotIn('role_id', $organization->roles()->whereIn('slug', $roleSlugs)->pluck('id'))->pluck('users.id')->all();
    }
}
