<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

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
                fn(Builder $query) => $query
                    ->whereRaw('LOWER(email) = ?', [Str::lower($user->email)])
                    ->whereNull('accepted_at')
                    ->where('expires_at', '>', now()),
            );
    }
}
