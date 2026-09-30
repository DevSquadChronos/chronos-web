<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Models\TrackingSession;

class RecordTrackingSessionTimeDelta
{
    public function handle(TrackingSession $trackingSession, int $elapsedMs): void
    {
        $trackingSession->increment('unsynced_elapsed_ms', $elapsedMs);
    }
}
