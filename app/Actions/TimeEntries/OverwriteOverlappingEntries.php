<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clears a member's range before a manual entry takes it: entries inside the range are removed,
 * entries that cross one edge are trimmed,
 * and an entry that spans the whole range is split around it.
 */
class OverwriteOverlappingEntries
{
    public function __construct(
        private readonly UpdateTimeEntry $updateTimeEntry,
        private readonly CreateTimeEntry $createTimeEntry,
        private readonly DeleteTimeEntry $deleteTimeEntry,
    ) {}

    public function handle(
        User $owner,
        User $actor,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        string $reason,
        ?TimeEntry $ignoring = null,
    ): void {
        DB::transaction(function () use ($owner, $actor, $startedAt, $endedAt, $reason, $ignoring): void {
            TimeEntry::query()
                ->where('user_id', $owner->id)
                ->whereNotNull('ended_at')
                ->withoutPto()
                ->when($ignoring instanceof TimeEntry, fn($query) => $query->whereKeyNot($ignoring->id))
                ->overlapping($startedAt, $endedAt)
                ->with('task')
                ->orderBy('started_at')
                ->get()
                ->each(fn(TimeEntry $entry) => $this->clear($entry, $owner, $actor, $startedAt, $endedAt, $reason));
        });
    }

    private function clear(
        TimeEntry $entry,
        User $owner,
        User $actor,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        string $reason,
    ): void {
        $entryStart = CarbonImmutable::instance($entry->started_at);
        $entryEnd   = CarbonImmutable::instance($entry->ended_at ?? $endedAt);

        $keepsHead = $entryStart->lessThan($startedAt);
        $keepsTail = $entryEnd->greaterThan($endedAt);

        if (!$keepsHead && !$keepsTail) {
            $this->deleteTimeEntry->handle($entry, $actor, $reason);

            return;
        }

        if ($keepsHead && $keepsTail) {
            $tail = $this->createTimeEntry->handle($owner, $actor, [
                'started_at'     => $endedAt,
                'ended_at'       => $entryEnd,
                'project_id'     => $entry->project_id,
                'task_id'        => $entry->task_id,
                'new_task_title' => null,
                'reason'         => $reason,
                'source'         => $entry->source,
            ], splitFrom: $entry);

            Screenshot::query()
                ->where('time_entry_id', $entry->id)
                ->where('captured_at', '>=', $endedAt)
                ->update(['time_entry_id' => $tail->id]);
        }

        $this->updateTimeEntry->handle($entry, $actor, [
            'started_at'     => $keepsHead ? $entryStart : $endedAt,
            'ended_at'       => $keepsHead ? $startedAt : $entryEnd,
            'project_id'     => $entry->project_id,
            'task_id'        => $entry->task_id,
            'new_task_title' => null,
            'reason'         => $reason,
        ]);
    }
}
