<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class InvitationPolicy
{
    public function delete(User $user, OrganizationInvitation $invitation): Response
    {
        return $this->manageMembers($user, $invitation);
    }

    public function resend(User $user, OrganizationInvitation $invitation): Response
    {
        return $this->manageMembers($user, $invitation);
    }

    private function manageMembers(User $user, OrganizationInvitation $invitation): Response
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        if ($organization === null || $invitation->organization_id !== $organization->id) {
            return Response::denyAsNotFound();
        }

        return $user->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers)
            ? Response::allow()
            : Response::deny();
    }
}
