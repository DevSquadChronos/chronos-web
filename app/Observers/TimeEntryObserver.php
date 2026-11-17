<?php

declare(strict_types = 1);

namespace App\Observers;

use App\Actions\ActivitySummary\QueueActivitySummaryRefresh;
use App\Models\Organization;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

class TimeEntryObserver
{
    public function __construct(private readonly QueueActivitySummaryRefresh $queueActivitySummaryRefresh) {}

    private const array COVERAGE_ATTRIBUTES = ['user_id', 'started_at', 'ended_at', 'project_id'];

    public function created(TimeEntry $entry): void
    {
        $this->refresh($entry, $this->span($entry->user_id, $entry->started_at, $entry->ended_at));
    }

    public function updated(TimeEntry $entry): void
    {
        if (!$entry->wasChanged(self::COVERAGE_ATTRIBUTES)) {
            return;
        }

        $this->refresh($entry, $this->span($entry->getOriginal('user_id'), $entry->getOriginal('started_at'), $entry->getOriginal('ended_at')));
        $this->refresh($entry, $this->span($entry->user_id, $entry->started_at, $entry->ended_at));
    }

    public function deleted(TimeEntry $entry): void
    {
        $this->refresh($entry, $this->span($entry->user_id, $entry->started_at, $entry->ended_at));
    }

    public function restored(TimeEntry $entry): void
    {
        $this->refresh($entry, $this->span($entry->user_id, $entry->started_at, $entry->ended_at));
    }

    /** @return ?array{int, CarbonImmutable, CarbonImmutable} */
    private function span(mixed $userId, mixed $startedAt, mixed $endedAt): ?array
    {
        if (!is_numeric($userId) || $startedAt === null) {
            return null;
        }

        return [
            (int) $userId,
            CarbonImmutable::parse($startedAt, 'UTC'),
            $endedAt === null ? CarbonImmutable::now() : CarbonImmutable::parse($endedAt, 'UTC'),
        ];
    }

    /** @param ?array{int, CarbonImmutable, CarbonImmutable} $span */
    private function refresh(TimeEntry $entry, ?array $span): void
    {
        $organization = tenant();

        if ($span === null || !$organization instanceof Organization || $organization->activity_summarized_until === null) {
            return;
        }

        try {
            $this->queueActivitySummaryRefresh->handle($organization, ...$span);
        } catch (Throwable $exception) {
            Log::error('Could not queue the activity summary refresh for a time entry', ['time_entry_id' => $entry->id, 'exception' => $exception]);
        }
    }
}
