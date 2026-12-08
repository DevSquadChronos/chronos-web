<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Organization>
 */
class OrganizationsBuilder extends Builder
{
    public function forSelfJoinOffer(User $user): self
    {
        return $this
            ->whereHas(
                'allowedDomains',
                fn(Builder $query) => $query->where('domain', $user->emailDomain()),
            )
            ->whereDoesntHave(
                'users',
                fn(Builder $query) => $query->where('users.id', $user->id),
            )
            ->whereDoesntHave(
                'invitations',
                fn(OrganizationInvitationsBuilder $query) => $query
                    ->whereRaw('LOWER(email) = ?', [str()->lower($user->email)])
                    ->pending(),
            );
    }
}
