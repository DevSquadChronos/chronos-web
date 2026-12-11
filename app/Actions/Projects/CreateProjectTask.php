<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Task;

class CreateProjectTask
{
    /** @param array<string, mixed> $attributes */
    public function handle(Project $project, array $attributes): Task
    {
        return Task::create([
            ...$attributes,
            'project_id' => $project->id,
        ]);
    }
}
