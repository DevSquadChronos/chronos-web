<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectTaskResource;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Collection;

class ListProjectTasks
{
    /** @return Collection<int, array<string, mixed>> */
    public function handle(Project $project): Collection
    {
        return Task::manualForProjectListing($project)
            ->get()
            ->map(fn(Task $task) => ProjectTaskResource::forTask($task));
    }
}
