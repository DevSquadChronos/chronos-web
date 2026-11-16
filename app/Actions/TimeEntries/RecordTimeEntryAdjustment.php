<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;

class RecordTimeEntryAdjustment
{
    /**
     * Before/after hold `SnapshotTimeEntry` snapshots. A creation has an empty `before`, a deletion an empty `after`,
     * and the tail re-created when an overwrite splits an entry carries `after.split_from` with the source entry id.
     *
     * @param ?array{before: array<string, mixed>, after: array<string, mixed>} $changes
     */
    public function handle(
        TimeEntry $entry,
        User $actor,
        TimeEntryAdjustmentAction $action,
        string $reason,
        ?array $changes = null,
    ): TimeEntryAdjustment {
        return TimeEntryAdjustment::query()->create([
            'time_entry_id' => $entry->id,
            'user_id'       => $actor->id,
            'action'        => $action,
            'reason'        => $reason,
            'changes'       => $changes,
        ]);
    }
}
