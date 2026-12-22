<?php

declare(strict_types = 1);

namespace App\Observers;

use App\Actions\ActivitySummary\QueueActivitySummaryRefresh;
use App\Actions\ActivitySummary\QueueNextSummaryWindow;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

readonly class ActivityObserver
{
    public function __construct(private QueueActivitySummaryRefresh $queueActivitySummaryRefresh) {}

    public function created(Activity $activity): void
    {
        $organization  = tenant();
        $capturedAt    = CarbonImmutable::instance($activity->captured_at);
        $graceStartsAt = CarbonImmutable::now()->subMinutes(QueueNextSummaryWindow::GRACE_MINUTES);

        if (!$organization instanceof Organization || $capturedAt->greaterThanOrEqualTo($graceStartsAt)) {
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
