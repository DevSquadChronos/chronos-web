<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Models\TimeEntry;

class SnapshotTimeEntry
{
    /** @return array{started_at: string, ended_at: ?string, project_id: int, task_id: ?int} */
    public function handle(TimeEntry $entry): array
    {
        return [
            'started_at' => $entry->started_at->toIso8601ZuluString('millisecond'),
            'ended_at'   => $entry->ended_at?->toIso8601ZuluString('millisecond'),
            'project_id' => $entry->project_id,
            'task_id'    => $entry->task_id,
        ];
    }
}
