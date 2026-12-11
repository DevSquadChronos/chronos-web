<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Task;

class CreateProjectTasksFromTemplate
{
    /** @param array<int, array<string, mixed>> $tasks */
    public function handle(Project $project, array $tasks): void
    {
        $timestamp = now();

        Task::insert(array_map(fn(array $task): array => [
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'title'           => $task['title'],
            'description'     => $task['description'] ?? null,
            'created_at'      => $timestamp,
            'updated_at'      => $timestamp,
        ], $tasks));
    }
}
