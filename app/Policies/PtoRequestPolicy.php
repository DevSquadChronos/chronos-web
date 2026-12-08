<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;

class PtoRequestPolicy
{
    use ResolvesCurrentOrganization;

    public function viewAny(User $user, Organization $organization): bool
    {
        return $organization->allowsPtoRequests();
    }

    public function create(User $user, Organization $organization): bool
    {
        return $organization->allowsPtoRequests();
    }

    public function cancel(User $user, PtoRequest $ptoRequest): bool
    {
        $organization = $this->currentOrganization();

        return !is_null($organization)
            && $organization->allowsPtoRequests()
            && $ptoRequest->user_id === $user->id
            && $ptoRequest->isPending();
    }

    public function viewApprovals(User $user, Organization $organization): bool
    {
        return $organization->allowsPtoRequests()
            && $user->hasOrganizationPermission($organization, OrganizationPermission::ApproveTimeOff);
    }

    public function approve(User $user, PtoRequest $ptoRequest): bool
    {
        return $this->decides($user, $ptoRequest) && ($ptoRequest->isPending() || $ptoRequest->isDeclined());
    }

    public function decline(User $user, PtoRequest $ptoRequest): bool
    {
        return $this->decides($user, $ptoRequest) && $ptoRequest->isPending();
    }

    /** Deciding is never open to the requester, and ignores the "allow requests" setting so existing requests never get stuck. */
    private function decides(User $user, PtoRequest $ptoRequest): bool
    {
        return $ptoRequest->user_id !== $user->id
            && $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ApproveTimeOff);
    }
}
