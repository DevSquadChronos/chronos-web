<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\User;

class TrackingSessionPolicy
{
    public function uploadScreenshot(User $user, TrackingSession $trackingSession, Organization $organization): bool
    {
        return $user->isMemberOf($organization) && $trackingSession->user_id === $user->id;
    }
}
