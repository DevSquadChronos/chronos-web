<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Models\OrganizationInvitation;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcceptOrganizationInvitation
{
    public function handle(OrganizationInvitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user) {
            $organization = $invitation->organization;

            if (!$organization->users()->where('users.id', $user->id)->exists()) {
                $organization->users()->attach($user, ['role_id' => $organization->roleIdFor($invitation->role)]);

                foreach ($invitation->custom_permissions ?? [] as $permission) {
                    OrganizationUserPermissionOverride::query()->forceCreate([
                        'organization_id' => $organization->id,
                        'user_id'         => $user->id,
                        'permission'      => $permission,
                        'granted'         => true,
                    ]);
                }
            }

            $user->update(['current_organization_id' => $organization->id]);
            $invitation->update(['accepted_at' => now()]);
            $user->refreshOrganizationPermissions($organization);
        });
    }
}
