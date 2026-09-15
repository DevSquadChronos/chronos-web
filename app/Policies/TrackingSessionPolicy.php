<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Models\TrackingSession;
use App\Models\User;

class TrackingSessionPolicy
{
    public function view(User $user, TrackingSession $trackingSession): bool
    {
        return $trackingSession->user_id === $user->id;
    }

    public function update(User $user, TrackingSession $trackingSession): bool
    {
        return $trackingSession->user_id === $user->id;
    }
}
