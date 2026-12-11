<?php

declare(strict_types = 1);

namespace App\Observers;

use App\Actions\ActivitySummary\QueueActivitySummaryRefresh;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

class TaskObserver
{
    /** @var array<int, array<int, array{int, CarbonImmutable, CarbonImmutable}>> */
    private static array $pendingRanges = [];

    public function __construct(private readonly QueueActivitySummaryRefresh $queueActivitySummaryRefresh) {}

    public function deleting(Task $task): void
    {
        if (!tenant() instanceof Organization) {
            return;
        }

        try {
            self::$pendingRanges[$task->id] = Activity::query()
                ->joinSub(TrackingSession::query()->select('id', 'user_id')->where('task_id', $task->id), 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
                ->toBase()
                ->selectRaw('sessions.user_id, MIN(activities.captured_at) as first_at, MAX(activities.captured_at) as last_at')
                ->groupBy('sessions.user_id')
                ->get()
                ->map(fn(object $range): array => [
                    (int) $range->user_id,
                    CarbonImmutable::parse((string) $range->first_at, 'UTC'),
                    CarbonImmutable::parse((string) $range->last_at, 'UTC')->addMinute(),
                ])
                ->all();
        } catch (Throwable $exception) {
            Log::error('Could not read the activity of a task being deleted', ['task_id' => $task->id, 'exception' => $exception]);
        }
    }

    public function deleted(Task $task): void
    {
        $organization = tenant();
        $ranges       = self::$pendingRanges[$task->id] ?? [];

        unset(self::$pendingRanges[$task->id]);

        if (!$organization instanceof Organization) {
            return;
        }

        foreach ($ranges as [$userId, $from, $to]) {
            try {
                $this->queueActivitySummaryRefresh->handle($organization, $userId, $from, $to);
            } catch (Throwable $exception) {
                Log::error('Could not queue the activity summary refresh for a deleted task', ['task_id' => $task->id, 'exception' => $exception]);
            }
        }
    }
}
