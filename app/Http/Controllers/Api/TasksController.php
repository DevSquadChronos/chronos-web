<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ListTasksRequest;
use App\Http\Resources\Api\TaskResource;
use App\Models\Organization;
use App\Models\Task;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class TasksController
{
    public function __invoke(ListTasksRequest $request, Organization $organization): JsonResponse
    {
        $userId = $request->user()->id;
        $window = $request->trackedWindow();

        /** @var Collection<int, Task> $tasks */
        $tasks = $organization->run(function () use ($userId, $window): Collection {
            $tasks = Task::query()->inLiveProjectsForMember($userId);

            if ($window !== null) {
                $tasks->withTrackedSecondsForMember($userId, $window['from'], $window['to']);
            }

            return $tasks->get();
        });

        return response()->json([
            'tasks' => TaskResource::collection($tasks),
        ]);
    }
}
