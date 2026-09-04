<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AssignedTaskResource;
use App\Models\Organization;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssignedTasksController
{
    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($request->user()->can('view', $organization), 404);

        $tasks = $organization->run(
            fn() => Task::query()->assignedToInLiveProjects($request->user()->id)->get()
        );

        return response()->json([
            'tasks' => AssignedTaskResource::collection($tasks),
        ]);
    }
}
