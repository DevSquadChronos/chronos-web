<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;

class InvitationPolicy
{
    public function delete(User $user, OrganizationInvitation $invitation): bool
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        return $organization !== null
            && $invitation->organization_id === $organization->id
            && $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }

    public function resend(User $user, OrganizationInvitation $invitation): bool
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        return $organization !== null
            && $invitation->organization_id === $organization->id
            && $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers);
    }
}
