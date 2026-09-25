<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Models\Activity;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;

class UploadActivity
{
    public function handle(TrackingSession $trackingSession, int $activityPercent, CarbonImmutable $capturedAt): bool
    {
        $activity = Activity::query()->firstOrCreate(
            [
                'tracking_session_id' => $trackingSession->id,
                'captured_at'         => $capturedAt,
            ],
            ['activity_percent' => $activityPercent],
        );

        return !$activity->wasRecentlyCreated;
    }
}
