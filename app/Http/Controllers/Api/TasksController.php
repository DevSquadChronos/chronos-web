<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\TaskResource;
use App\Models\Organization;
use App\Models\Task;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TasksController
{
    use AuthorizesRequests;

    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        $tasks = $organization->run(
            fn() => Task::query()->inLiveProjectsForMember($request->user()->id)->get()
        );

        return response()->json([
            'tasks' => TaskResource::collection($tasks),
        ]);
    }
}
