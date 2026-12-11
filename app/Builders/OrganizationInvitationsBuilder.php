<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\InvitationStatus;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<OrganizationInvitation>
 */
class OrganizationInvitationsBuilder extends Builder
{
    /**
     * Invitations that have not been accepted and have not expired yet.
     */
    public function pending(): self
    {
        return $this
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now());
    }

    public function forPendingInvitationsListing(
        Organization $organization,
        ?string $search,
        ?string $role,
        ?InvitationStatus $status,
        ?string $sortDirection,
    ): self {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->with('inviter')
            ->when($search, fn(self $query, string $search) => $query->where(
                fn(Builder $searchQuery) => $searchQuery
                    ->where('email', 'like', "%$search%")
                    ->orWhereHas(
                        'inviter',
                        fn(Builder $inviterQuery) => $inviterQuery->where('name', 'like', "%$search%"),
                    ),
            ))
            ->when($role, fn(self $query, string $role) => $query->where('role', $role))
            ->when(
                $status === InvitationStatus::Expired,
                fn(self $query) => $query->where('expires_at', '<=', now()),
            )
            ->when(
                $status === InvitationStatus::Pending,
                fn(self $query) => $query->pending(),
            )
            ->when(
                $sortDirection,
                fn(self $query, string $sortDirection) => $query->orderBy('created_at', $sortDirection),
                fn(self $query)                        => $query->latest('id')
            );
    }
}
