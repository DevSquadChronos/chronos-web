<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Projects\CreatePinnedTask;
use App\Http\Requests\Api\StoreTaskRequest;
use App\Http\Resources\Api\TaskResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class StoreTaskController
{
    public function __invoke(StoreTaskRequest $request, Organization $organization, CreatePinnedTask $createPinnedTask): JsonResponse
    {
        /** @var Project $project */
        $project = $request->project();
        $member  = $request->user();

        $task = $createPinnedTask->handle(
            $project,
            $member,
            $request->string('title')->toString(),
            $request->validated('description'),
            $request->assignToMe(),
            $request->today(),
        );

        $task->setAttribute('project_name', $project->name)
            ->setAttribute('pinned_today', true)
            ->setAttribute('tracked_seconds_today', 0)
            ->setAttribute(TaskResource::REQUESTER_ATTRIBUTE, $member);

        return response()->json(['task' => new TaskResource($task)], 201);
    }
}
