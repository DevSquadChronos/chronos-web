<?php

declare(strict_types = 1);

namespace App\Actions\Security;

use App\Enums\SecurityEventStatus;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;

class ChangeSecurityEventStatus
{
    /**
     * Records who changed the status and when. Setting the status the event already has keeps the earlier change.
     */
    public function handle(SuspiciousActivityEvent $event, SecurityEventStatus $status, User $changedBy): void
    {
        if ($event->status === $status) {
            return;
        }

        $event->forceFill([
            'status'            => $status,
            'status_changed_by' => $changedBy->id,
            'status_changed_at' => now(),
        ])->save();
    }
}
