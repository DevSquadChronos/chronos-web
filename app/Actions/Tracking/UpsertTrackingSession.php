<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\DTO\Tracking\TrackingPeriodDTO;
use App\DTO\Tracking\TrackingSessionSyncDTO;
use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Screenshot;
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
    public function handle(User $member, TrackingSessionSyncDTO $sync): TrackingSession
    {
        return DB::transaction(function () use ($member, $sync): TrackingSession {
            $duration = new TrackedDuration($sync->periods);

            $session = TrackingSession::query()->updateOrCreate(
                [
                    'client_session_id' => $sync->clientSessionId,
                    'user_id'           => $member->id,
                ],
                [
                    'task_id'             => $sync->taskId,
                    'started_at'          => $sync->startedAt,
                    'status'              => $sync->status,
                    'duration_seconds'    => $duration->totalSeconds(),
                    'unsynced_elapsed_ms' => 0,
                ]
            );

            $change = $this->syncPeriods($session, $sync->periods, $duration);

            if ($change instanceof TimeEntryAdjustmentAction) {
                /** @var Organization $organization */
                $organization = tenant();

                TimeEntryChanged::dispatch($member->id, $organization->slug, $change);
            }

            return $session;
        });
    }

    /** @param array<int, TrackingPeriodDTO> $periods */
    private function syncPeriods(TrackingSession $session, array $periods, TrackedDuration $duration): ?TimeEntryAdjustmentAction
    {
        $projectId = $this->projectIdFor($session);

        /** @var Collection<string, TrackingSessionPeriod> $existing */
        $existing = $session->periods()
            ->get()
            ->keyBy(fn(TrackingSessionPeriod $period): string => $this->instantKey($period->started_at));

        $entries   = $this->entriesOf($existing);
        $discarded = $this->discardedSecondsByEntry($entries->keys()->all());

        $submitted = [];
        $changes   = [];

        foreach ($periods as $index => $period) {
            $key         = $this->instantKey($period->startedAt);
            $submitted[] = $key;

            $stored = $existing->get($key) ?? new TrackingSessionPeriod([
                'tracking_session_id' => $session->id,
                'started_at'          => $period->startedAt,
            ]);

            $stored->ended_at = $period->endedAt;
            $stored->save();

            $entry = $entries->get($stored->time_entry_id) ?? new TimeEntry();

            $changes[] = $this->projectTimeEntry(
                $session,
                $stored,
                $entry,
                $period,
                $duration->secondsForPeriod($index),
                $projectId,
                $entry->exists ? ($discarded[$entry->id] ?? 0) : 0,
            );
        }

        $existing
            ->reject(fn(TrackingSessionPeriod $period, string $key): bool => in_array($key, $submitted, true))
            ->each(function (TrackingSessionPeriod $period) use ($entries, &$changes): void {
                $changes[] = $this->discardTimeEntry($period, $entries->get($period->time_entry_id));
                $period->delete();
            });

        return $this->collapsedChange($changes);
    }

    /** @param array<int, ?TimeEntryAdjustmentAction> $changes */
    private function collapsedChange(array $changes): ?TimeEntryAdjustmentAction
    {
        $distinct = array_values(array_unique(array_filter($changes), SORT_REGULAR));

        return match (count($distinct)) {
            0       => null,
            1       => $distinct[0],
            default => TimeEntryAdjustmentAction::Updated,
        };
    }

    private function projectTimeEntry(
        TrackingSession $session,
        TrackingSessionPeriod $period,
        TimeEntry $entry,
        TrackingPeriodDTO $submitted,
        int $seconds,
        int $projectId,
        int $discardedSeconds,
    ): ?TimeEntryAdjustmentAction {
        if ($entry->isManuallyAdjusted()) {
            return null;
        }

        $entry->fill([
            'project_id'       => $projectId,
            'task_id'          => $session->task_id,
            'user_id'          => $session->user_id,
            'started_at'       => $submitted->startedAt,
            'ended_at'         => $submitted->endedAt,
            'captured_seconds' => $seconds,
            'tracked_seconds'  => max(0, $seconds - $discardedSeconds),
        ])->save();

        if ($period->time_entry_id !== $entry->id) {
            $period->time_entry_id = $entry->id;
            $period->save();
        }

        return match (true) {
            $entry->wasRecentlyCreated => TimeEntryAdjustmentAction::Created,
            $entry->wasChanged()       => TimeEntryAdjustmentAction::Updated,
            default                    => null,
        };
    }

    private function discardTimeEntry(TrackingSessionPeriod $period, ?TimeEntry $entry): ?TimeEntryAdjustmentAction
    {
        if (!$entry instanceof TimeEntry) {
            return null;
        }

        $period->time_entry_id = null;
        $period->save();

        if ($entry->isManuallyAdjusted()) {
            return null;
        }

        $entry->delete();

        return TimeEntryAdjustmentAction::Deleted;
    }

    /**
     * @param  Collection<string, TrackingSessionPeriod> $periods
     * @return Collection<int, TimeEntry>
     */
    private function entriesOf(Collection $periods): Collection
    {
        $entryIds = $periods->pluck('time_entry_id')->filter()->unique()->values()->all();

        if ($entryIds === []) {
            /** @var Collection<int, TimeEntry> $empty */
            $empty = new Collection();

            return $empty;
        }

        /** @var Collection<int, TimeEntry> $entries */
        $entries = TimeEntry::query()->whereKey($entryIds)->get()->keyBy('id');

        return $entries;
    }

    /**
     * @param  array<int, int>   $entryIds
     * @return array<int, int>
     */
    private function discardedSecondsByEntry(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        /** @var array<int, int> $totals */
        $totals = Screenshot::query()
            ->fromSub(
                Screenshot::query()
                    ->onlyTrashed()
                    ->whereIn('time_entry_id', $entryIds)
                    ->groupBy('time_entry_id', 'captured_at')
                    ->selectRaw('time_entry_id, max(duration_seconds) as moment_seconds'),
                'screenshots',
            )
            ->withoutGlobalScopes()
            ->groupBy('time_entry_id')
            ->selectRaw('time_entry_id, sum(moment_seconds) as discarded_seconds')
            ->pluck('discarded_seconds', 'time_entry_id')
            ->map(fn(mixed $seconds): int => (int) $seconds)
            ->all();

        return $totals;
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
