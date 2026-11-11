<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Models\Task;

class ResolveEntryTask
{
    public function handle(?int $projectId, ?int $taskId, ?string $newTaskTitle): ?int
    {
        if ($projectId !== null && $newTaskTitle !== null && $newTaskTitle !== '') {
            return Task::query()->create([
                'project_id' => $projectId,
                'title'      => $newTaskTitle,
                'is_ad_hoc'  => true,
            ])->id;
        }

        return $taskId === 0 ? null : $taskId;
    }
}
