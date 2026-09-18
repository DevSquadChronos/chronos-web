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
        $tasks = Task::forProjectTasksListing($project)->get();

        /** @var Collection<int, int> $assigneeIds */
        $assigneeIds = $tasks->pluck('assigned_user_id')->filter()->unique();

        /** @var Collection<int, User> $assignees */
        $assignees = $assigneeIds->isEmpty()
            ? collect()
            : User::whereIn('id', $assigneeIds)->get()->keyBy('id');

        return $tasks->map(fn(Task $task) => ProjectTaskResource::forTask(
            $task,
            $task->assigned_user_id === null ? null : $assignees->get($task->assigned_user_id)
        ));
    }
}
