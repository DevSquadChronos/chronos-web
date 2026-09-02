<?php

declare(strict_types = 1);

namespace App\Support;

use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\User;
use Illuminate\Support\Collection;

class SelfJoinOffer
{
    /** @return Collection<int, Organization> */
    public function for(User $user): Collection
    {
        if (!$this->isEligible($user)) {
            return new Collection();
        }

        /** @var Collection<int, Organization> $organizations */
        $organizations = Organization::query()->forSelfJoinOffer($user)->orderBy('name')->get();

        return $organizations;
    }

    public function existsFor(User $user): bool
    {
        return $this->isEligible($user)
            && Organization::query()->forSelfJoinOffer($user)->exists();
    }

    public function matchFor(User $user, Organization $organization): ?OrganizationAllowedDomain
    {
        if (!$this->isEligible($user)) {
            return null;
        }

        $offered = Organization::query()
            ->forSelfJoinOffer($user)
            ->whereKey($organization->getKey())
            ->exists();

        if (!$offered) {
            return null;
        }

        return OrganizationAllowedDomain::query()
            ->forOrganization($organization)
            ->matchingDomain($user->emailDomain())
            ->first();
    }

    private function isEligible(User $user): bool
    {
        return $user->google_id !== null
            && $user->hasVerifiedEmail()
            && $user->emailDomain() !== '';
    }
}
