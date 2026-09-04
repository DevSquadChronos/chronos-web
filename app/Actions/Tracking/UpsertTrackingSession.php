<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingSessionStatus;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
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
     *     ended_at: ?CarbonImmutable,
     *     status: TrackingSessionStatus,
     *     periods: array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}>
     * } $state
     */
    public function handle(User $member, array $state): TrackingSession
    {
        return DB::transaction(function () use ($member, $state): TrackingSession {
            $session = TrackingSession::query()->updateOrCreate(
                ['client_session_id' => $state['client_session_id']],
                [
                    'user_id'          => $member->id,
                    'task_id'          => $state['task_id'],
                    'started_at'       => $state['started_at'],
                    'ended_at'         => $state['ended_at'],
                    'status'           => $state['status'],
                    'duration_seconds' => $this->durationInSeconds($state['periods']),
                ]
            );

            $this->syncPeriods($session, $state['periods']);

            return $session;
        });
    }

    /**
     * Periods are matched on their start instant rather than replaced wholesale, so a
     * period keeps its id — and therefore the time entry and screenshots hanging off
     * it — across the upserts the tracker sends on every transition.
     *
     * @param array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}> $periods
     */
    private function syncPeriods(TrackingSession $session, array $periods): void
    {
        $projectId = $this->projectIdFor($session);

        /** @var Collection<string, TrackingSessionPeriod> $existing */
        $existing = $session->periods()
            ->get()
            ->keyBy(fn(TrackingSessionPeriod $period): string => $this->instantKey($period->started_at));

        $submitted = [];

        foreach ($periods as $period) {
            $key         = $this->instantKey($period['started_at']);
            $submitted[] = $key;

            $stored = $existing->get($key) ?? new TrackingSessionPeriod([
                'tracking_session_id' => $session->id,
                'started_at'          => $period['started_at'],
            ]);

            $stored->ended_at = $period['ended_at'];
            $stored->save();

            $this->projectTimeEntry($session, $stored, $projectId);
        }

        $existing
            ->reject(fn(TrackingSessionPeriod $period, string $key): bool => in_array($key, $submitted, true))
            ->each(function (TrackingSessionPeriod $period): void {
                $this->discardTimeEntry($period);
                $period->delete();
            });
    }

    /**
     * Mirrors a closed period into the time entry the dashboard aggregates. An open
     * period holds no confirmed time yet, so it projects nothing.
     */
    private function projectTimeEntry(TrackingSession $session, TrackingSessionPeriod $period, int $projectId): void
    {
        if ($period->ended_at === null) {
            $this->discardTimeEntry($period);

            return;
        }

        $seconds = (int) $period->started_at->diffInSeconds($period->ended_at);

        $entry = $this->timeEntryOf($period) ?? new TimeEntry();

        $entry->fill([
            'project_id'       => $projectId,
            'task_id'          => $session->task_id,
            'user_id'          => $session->user_id,
            'started_at'       => $period->started_at,
            'ended_at'         => $period->ended_at,
            'tracked_seconds'  => $seconds,
            'captured_seconds' => $seconds,
        ])->save();

        if ($period->time_entry_id !== $entry->id) {
            $period->time_entry_id = $entry->id;
            $period->save();
        }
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
        return $instant->clone()->utc()->format('Y-m-d H:i:s');
    }

    /**
     * The open period of a running session is deliberately excluded, so replaying
     * the same payload always yields the same duration.
     *
     * @param array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}> $periods
     */
    private function durationInSeconds(array $periods): int
    {
        $closed = array_filter($periods, fn(array $period): bool => $period['ended_at'] instanceof CarbonImmutable);

        return (int) array_sum(array_map(
            fn(array $period): int => (int) $period['started_at']->diffInSeconds($period['ended_at']),
            $closed
        ));
    }
}
