<?php

declare(strict_types = 1);

namespace App\Actions\Roles;

use App\Jobs\RefreshUsersPermissions;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeleteRole
{
    /**
     * @throws Throwable
     */
    public function handle(Organization $organization, Role $role): void
    {
        $affectedUserIds = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('role_id', $role->id)
            ->pluck('user_id');

        DB::transaction(function () use ($organization, $role): void {
            OrganizationUser::query()
                ->where('organization_id', $organization->id)
                ->where('role_id', $role->id)
                ->update(['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

            $role->delete();
        });

        if ($affectedUserIds->isNotEmpty()) {
            RefreshUsersPermissions::dispatch($organization, $affectedUserIds);
        }
    }
}
