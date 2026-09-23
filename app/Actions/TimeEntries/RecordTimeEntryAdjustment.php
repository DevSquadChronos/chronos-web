<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;

class RecordTimeEntryAdjustment
{
    /** @param ?array{before: array<string, mixed>, after: array<string, mixed>} $changes */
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

    /** @return array<string, mixed> */
    public function snapshot(TimeEntry $entry): array
    {
        return [
            'started_at' => $entry->started_at->toIso8601ZuluString('millisecond'),
            'ended_at'   => $entry->ended_at?->toIso8601ZuluString('millisecond'),
            'project_id' => $entry->project_id,
            'task_id'    => $entry->task_id,
        ];
    }
}
