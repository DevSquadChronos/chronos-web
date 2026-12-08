<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Models\MonthlyHourTarget;
use App\Models\User;

class MonthlyHourTargetPolicy
{
    use ResolvesCurrentOrganization;

    public function viewAny(User $user): bool
    {
        $organization = $this->currentOrganization();

        return !is_null($organization) && $user->isMemberOf($organization);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, MonthlyHourTarget $monthlyHourTarget): bool
    {
        return $this->owns($user, $monthlyHourTarget);
    }

    public function delete(User $user, MonthlyHourTarget $monthlyHourTarget): bool
    {
        return $this->owns($user, $monthlyHourTarget);
    }

    public function restore(User $user, MonthlyHourTarget $monthlyHourTarget): bool
    {
        return $this->owns($user, $monthlyHourTarget);
    }

    private function owns(User $user, MonthlyHourTarget $target): bool
    {
        $organization = $this->currentOrganization();

        return !is_null($organization)
            && $target->organization_id === $organization->id
            && $target->user_id === $user->id
            && $user->isMemberOf($organization);
    }
}
