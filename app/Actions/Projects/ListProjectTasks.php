<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectTaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListProjectTasks
{
    private const int PER_PAGE = 15;

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function handle(Project $project): LengthAwarePaginator
    {
        $tasks = Task::forProjectTasksListing($project)
            ->paginate(self::PER_PAGE, ['*'], 'tasksPage')
            ->onEachSide(1)
            ->withQueryString();

        /** @var Collection<int, int> $assigneeIds */
        $assigneeIds = collect($tasks->items())->pluck('assigned_user_id')->filter()->unique();

        /** @var Collection<int, User> $assignees */
        $assignees = $assigneeIds->isEmpty()
            ? collect()
            : User::whereIn('id', $assigneeIds)->get()->keyBy('id');

        return $tasks->through(fn(Task $task) => ProjectTaskResource::forTask(
            $task,
            $task->assigned_user_id === null ? null : $assignees->get($task->assigned_user_id)
        ));
    }
}
