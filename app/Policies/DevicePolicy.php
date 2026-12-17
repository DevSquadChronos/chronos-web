<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class DevicePolicy
{
    public function store(User $user, Organization $organization): bool
    {
        return $user->isMemberOf($organization);
    }
}
