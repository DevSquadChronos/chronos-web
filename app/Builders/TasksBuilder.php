<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Task>
 */
class TasksBuilder extends Builder
{
    public function forProjectTasksListing(Project $project): self
    {
        return $this
            ->forProject($project)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
