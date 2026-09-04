<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\TrackingSessionStatus;
use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<TrackingSession>
 */
class TrackingSessionsBuilder extends Builder
{
    public function activeFor(int $userId): self
    {
        return $this
            ->where('user_id', $userId)
            ->where('status', '!=', TrackingSessionStatus::Stopped)
            ->latest('started_at')
            ->latest('id');
    }

    public function forClientSession(string $clientSessionId): self
    {
        return $this->where('client_session_id', $clientSessionId);
    }
}
