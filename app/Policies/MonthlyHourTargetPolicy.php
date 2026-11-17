<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\User;

class MonthlyHourTargetPolicy
{
    public function viewAny(User $user): bool
    {
        $organization = tenant();

        return $organization instanceof Organization && $user->isMemberOf($organization);
    }

    public function view(User $user, MonthlyHourTarget $monthlyHourTarget): bool
    {
        return $this->owns($user, $monthlyHourTarget);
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

    public function forceDelete(User $user, MonthlyHourTarget $monthlyHourTarget): bool
    {
        return false;
    }

    private function owns(User $user, MonthlyHourTarget $target): bool
    {
        $organization = tenant();

        return $organization instanceof Organization
            && $target->organization_id === $organization->id
            && $target->user_id === $user->id
            && $user->isMemberOf($organization);
    }
}
