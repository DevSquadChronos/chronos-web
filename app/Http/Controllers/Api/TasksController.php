<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Builders\TasksBuilder;
use App\Http\Requests\Api\ListTasksRequest;
use App\Http\Resources\Api\TaskResource;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class TasksController
{
    public function __invoke(ListTasksRequest $request, Organization $organization): JsonResponse
    {
        $userId = $request->user()->id;
        $window = $request->trackedWindow();

        /** @var Collection<int, Task> $tasks */
        $tasks = Task::query()
            ->inLiveProjectsForMember($userId)
            ->withPinnedForMemberOn($userId, $request->today())
            ->withTimeboxForMember($userId)
            ->when(
                $window,
                fn(TasksBuilder $query): TasksBuilder => $query
                    ->withTrackedSecondsForMember($userId, $window['from'], $window['to'])
                    ->withAllTimeTrackedSecondsForMember($userId)
            )
            ->get();

        $this->attachRequesters($tasks);

        return response()->json([
            'tasks' => TaskResource::collection($tasks),
        ]);
    }

    /** @param Collection<int, Task> $tasks */
    private function attachRequesters(Collection $tasks): void
    {
        $requesters = User::query()
            ->whereKey($tasks->pluck('requested_by_user_id')->filter()->unique())
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $tasks->each(fn(Task $task) => $task->setAttribute(
            TaskResource::REQUESTER_ATTRIBUTE,
            $requesters->get($task->requested_by_user_id),
        ));
    }
}
