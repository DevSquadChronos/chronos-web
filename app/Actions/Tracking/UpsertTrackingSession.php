<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingSessionStatus;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use App\Support\Tracking\TrackedDuration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UpsertTrackingSession
{
    /**
     * @param array{
     *     client_session_id: string,
     *     task_id: int,
     *     started_at: CarbonImmutable,
     *     status: TrackingSessionStatus,
     *     periods: array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}>
     * } $state
     */
    public function handle(User $member, array $state): TrackingSession
    {
        return DB::transaction(function () use ($member, $state): TrackingSession {
            $periods  = array_values($state['periods']);
            $duration = new TrackedDuration($periods);

            $session = TrackingSession::query()->updateOrCreate(
                ['client_session_id' => $state['client_session_id']],
                [
                    'user_id'          => $member->id,
                    'task_id'          => $state['task_id'],
                    'started_at'       => $state['started_at'],
                    'status'           => $state['status'],
                    'duration_seconds' => $duration->totalSeconds(),
                ]
            );

            $this->syncPeriods($session, $periods, $duration);

            return $session;
        });
    }

    /** @param array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}> $periods */
    private function syncPeriods(TrackingSession $session, array $periods, TrackedDuration $duration): void
    {
        $projectId = $this->projectIdFor($session);

        /** @var Collection<string, TrackingSessionPeriod> $existing */
        $existing = $session->periods()
            ->get()
            ->keyBy(fn(TrackingSessionPeriod $period): string => $this->instantKey($period->started_at));

        $submitted = [];

        foreach ($periods as $index => $period) {
            $key         = $this->instantKey($period['started_at']);
            $submitted[] = $key;

            $stored = $existing->get($key) ?? new TrackingSessionPeriod([
                'tracking_session_id' => $session->id,
                'started_at'          => $period['started_at'],
            ]);

            $stored->ended_at = $period['ended_at'];
            $stored->save();

            $this->projectTimeEntry($session, $stored, $period, $duration->secondsForPeriod($index), $projectId);
        }

        $existing
            ->reject(fn(TrackingSessionPeriod $period, string $key): bool => in_array($key, $submitted, true))
            ->each(function (TrackingSessionPeriod $period): void {
                $this->discardTimeEntry($period);
                $period->delete();
            });
    }

    /** @param array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable} $submitted */
    private function projectTimeEntry(
        TrackingSession $session,
        TrackingSessionPeriod $period,
        array $submitted,
        int $seconds,
        int $projectId,
    ): void {
        $entry = $this->timeEntryOf($period) ?? new TimeEntry();

        $entry->fill([
            'project_id'       => $projectId,
            'task_id'          => $session->task_id,
            'user_id'          => $session->user_id,
            'started_at'       => $submitted['started_at'],
            'ended_at'         => $submitted['ended_at'],
            'captured_seconds' => $seconds,
            'tracked_seconds'  => max(0, $seconds - $this->discardedSecondsOf($entry)),
        ])->save();

        if ($period->time_entry_id !== $entry->id) {
            $period->time_entry_id = $entry->id;
            $period->save();
        }
    }

    private function discardedSecondsOf(TimeEntry $entry): int
    {
        if (!$entry->exists) {
            return 0;
        }

        return (int) $entry->screenshots()->onlyTrashed()->sum('duration_seconds');
    }

    private function discardTimeEntry(TrackingSessionPeriod $period): void
    {
        $entry = $this->timeEntryOf($period);

        if (!$entry instanceof TimeEntry) {
            return;
        }

        $period->time_entry_id = null;
        $period->save();

        $entry->delete();
    }

    private function timeEntryOf(TrackingSessionPeriod $period): ?TimeEntry
    {
        if ($period->time_entry_id === null) {
            return null;
        }

        return TimeEntry::query()->find($period->time_entry_id);
    }

    private function projectIdFor(TrackingSession $session): int
    {
        /** @var int $projectId */
        $projectId = Task::query()->whereKey($session->task_id)->value('project_id');

        return $projectId;
    }

    private function instantKey(CarbonImmutable $instant): string
    {
        return $instant->clone()->utc()->format('Y-m-d H:i:s.v');
    }
}
