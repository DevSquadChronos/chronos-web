<?php

declare(strict_types = 1);

namespace App\Observers;

use App\Actions\ActivitySummary\QueueActivitySummaryRefresh;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ActivityObserver
{
    public function __construct(private readonly QueueActivitySummaryRefresh $queueActivitySummaryRefresh) {}

    public function created(Activity $activity): void
    {
        $organization = tenant();

        if (!$organization instanceof Organization || $organization->activity_summarized_until === null) {
            return;
        }

        $capturedAt = CarbonImmutable::instance($activity->captured_at);

        if ($capturedAt->greaterThanOrEqualTo($organization->activity_summarized_until)) {
            return;
        }

        try {
            $userId = (int) TrackingSession::query()->whereKey($activity->tracking_session_id)->value('user_id');

            $this->queueActivitySummaryRefresh->handle($organization, $userId, $capturedAt, $capturedAt->addMinute());
        } catch (Throwable $exception) {
            Log::error('Could not queue the activity summary refresh for a late sample', ['activity_id' => $activity->id, 'exception' => $exception]);
        }
    }
}
