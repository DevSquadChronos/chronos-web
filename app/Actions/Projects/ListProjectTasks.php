<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectTaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        $taskIds = collect($tasks->items())->pluck('id');

        /** @var Collection<int, Collection<int, int>> $assigneeIdsByTask */
        $assigneeIdsByTask = DB::table('task_user')
            ->whereIn('task_id', $taskIds)
            ->get(['task_id', 'user_id'])
            ->groupBy('task_id')
            ->map(fn($rows) => $rows->pluck('user_id'));

        $allAssigneeIds = $assigneeIdsByTask->flatten()->unique();

        /** @var Collection<int, User> $usersById */
        $usersById = $allAssigneeIds->isEmpty()
            ? collect()
            : User::whereIn('id', $allAssigneeIds)->get()->keyBy('id');

        return $tasks->through(function (Task $task) use ($assigneeIdsByTask, $usersById) {
            $assignees = ($assigneeIdsByTask->get($task->id) ?? collect())
                ->map(fn(int $userId) => $usersById->get($userId))
                ->filter()
                ->values();

            return ProjectTaskResource::forTask($task, $assignees);
        });
    }
}
