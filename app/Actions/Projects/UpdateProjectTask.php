<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Task;

class UpdateProjectTask
{
    /** @param array<string, mixed> $attributes */
    public function handle(Task $task, array $attributes): Task
    {
        $task->update($attributes);

        return $task;
    }
}
