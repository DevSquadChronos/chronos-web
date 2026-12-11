<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class InvitationPolicy
{
    use ResolvesCurrentOrganization;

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
        return $this->authorizeCurrentOrganizationRecord($user, $invitation->organization_id, OrganizationPermission::ManageMembers);
    }
}
