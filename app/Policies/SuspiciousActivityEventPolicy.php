<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class SuspiciousActivityEventPolicy
{
    /**
     * Any active member may report their own suspicious activity. No monitoring setting covers commands or
     * artificial activity yet; once the desktop app collects them, gate this on those settings like
     * UsbDeviceEventPolicy does.
     */
    public function store(User $user, Organization $organization): bool
    {
        return $user->isMemberOf($organization);
    }
}
