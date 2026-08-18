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
    public function handle(
        Organization $organization,
        Collection $roles,
        ?string $search = null,
        ?string $role = null,
        ?string $invitedBy = null,
        ?string $sortDirection = null,
    ): LengthAwarePaginator {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->with('inviter')
            ->when($search, fn($query, $search) => $query->where('email', 'like', "%{$search}%"))
            ->when($role, fn($query, $role) => $query->where('role', $role))
            ->when($invitedBy, fn($query, $invitedBy) => $query->whereHas(
                'inviter',
                fn($inviterQuery) => $inviterQuery->where('name', 'like', "%{$invitedBy}%"),
            ))
            ->when(
                $sortDirection,
                fn($query, $sortDirection) => $query->orderBy('created_at', $sortDirection),
                fn($query)                 => $query->latest('id')
            )
            ->paginate(15, ['*'], 'pendingPage')
            ->onEachSide(1)
            ->through(fn(OrganizationInvitation $invitation) => new PendingInvitationResource($invitation, $roles)->resolve())
            ->withQueryString();
    }
}
