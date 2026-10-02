<?php

declare(strict_types = 1);

namespace App\Actions\SelfJoin;

use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class JoinOrganizationByDomain
{
    public function handle(Organization $organization, User $user, OrganizationAllowedDomain $allowedDomain): void
    {
        DB::transaction(function () use ($organization, $user, $allowedDomain) {
            $organization->users()->attach($user, ['role_id' => $organization->roleIdFor($allowedDomain->default_role)]);

            foreach ($allowedDomain->custom_permissions ?? [] as $permission) {
                OrganizationUserPermissionOverride::query()->forceCreate([
                    'organization_id' => $organization->id,
                    'user_id'         => $user->id,
                    'permission'      => $permission,
                    'granted'         => true,
                ]);
            }

            $user->update(['current_organization_id' => $organization->id]);
            $user->refreshOrganizationPermissions($organization);
        });
    }
}
