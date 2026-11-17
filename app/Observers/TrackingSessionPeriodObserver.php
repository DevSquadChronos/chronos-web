<?php

declare(strict_types = 1);

namespace App\Observers;

use App\Actions\ActivitySummary\QueueActivitySummaryRefresh;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

class TrackingSessionPeriodObserver
{
    public function __construct(private readonly QueueActivitySummaryRefresh $queueActivitySummaryRefresh) {}

    public function created(TrackingSessionPeriod $period): void
    {
        $this->refresh($period, $period->started_at, $period->ended_at);
    }

    public function updated(TrackingSessionPeriod $period): void
    {
        if (!$period->wasChanged(['started_at', 'ended_at', 'tracking_session_id'])) {
            return;
        }

        $this->refresh($period, $period->getOriginal('started_at'), $period->getOriginal('ended_at'));
        $this->refresh($period, $period->started_at, $period->ended_at);
    }

    public function deleted(TrackingSessionPeriod $period): void
    {
        $this->refresh($period, $period->started_at, $period->ended_at);
    }

    private function refresh(TrackingSessionPeriod $period, mixed $startedAt, mixed $endedAt): void
    {
        $organization = tenant();

        if ($startedAt === null || !$organization instanceof Organization || $organization->activity_summarized_until === null) {
            return;
        }

        try {
            $userId = (int) TrackingSession::query()->whereKey($period->tracking_session_id)->value('user_id');

            $this->queueActivitySummaryRefresh->handle(
                $organization,
                $userId,
                CarbonImmutable::parse($startedAt, 'UTC'),
                $endedAt === null ? CarbonImmutable::now() : CarbonImmutable::parse($endedAt, 'UTC'),
            );
        } catch (Throwable $exception) {
            Log::error('Could not queue the activity summary refresh for a timer period', ['tracking_session_period_id' => $period->id, 'exception' => $exception]);
        }
    }
}
