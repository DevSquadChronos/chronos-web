<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

class CreateProjectTasksFromTemplate
{
    /** @param array<int, array<string, mixed>> $tasks */
    public function handle(Project $project, array $tasks): void
    {
        DB::transaction(function () use ($project, $tasks) {
            foreach ($tasks as $task) {
                Task::create([
                    'project_id'  => $project->id,
                    'title'       => $task['title'],
                    'description' => $task['description'] ?? null,
                ]);
            }
        });
    }
}
