<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectTaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

class ListProjectTasks
{
    /** @return Collection<int, array<string, mixed>> */
    public function handle(Project $project): Collection
    {
        $tasks = Task::query()
            ->forProjectTasksListing($project)
            ->get();

        if ($tasks->isEmpty()) {
            return collect();
        }

        /** @var Collection<int, User> $assignees */
        $assignees = User::query()
            ->whereIn('id', $tasks->pluck('assigned_user_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        return $tasks->map(fn(Task $task) => ProjectTaskResource::forTask(
            $task,
            $task->assigned_user_id === null ? null : $assignees->get($task->assigned_user_id)
        ));
    }
}
