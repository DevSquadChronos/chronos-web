<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Arr;

class CreateProjectTask
{
    /** @param array<string, mixed> $attributes */
    public function handle(Project $project, array $attributes): Task
    {
        $assigneeIds = Arr::pull($attributes, 'assignee_ids', []);

        $task = Task::create([
            ...$attributes,
            'project_id' => $project->id,
        ]);

        if ($assigneeIds !== []) {
            $task->syncAssignees($assigneeIds);
        }

        return $task;
    }
}
