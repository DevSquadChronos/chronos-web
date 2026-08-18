<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Http\Resources\PendingInvitationResource;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListPendingInvitations
{
    /**
     * @param  Collection<string, Role>  $roles
     * @return LengthAwarePaginator<int, mixed>
     */
    public function handle(Organization $organization, Collection $roles): LengthAwarePaginator
    {
        return OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->with('inviter')
            ->latest('id')
            ->paginate(15, ['*'], 'pendingPage')
            ->onEachSide(1)
            ->through(fn(OrganizationInvitation $invitation) => new PendingInvitationResource($invitation, $roles)->resolve())
            ->withQueryString();
    }
}
