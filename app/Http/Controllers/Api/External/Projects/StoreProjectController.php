<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Projects;

use App\Http\Requests\Api\External\Projects\StoreProjectRequest;
use App\Http\Resources\Api\External\ProjectResource;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class StoreProjectController
{
    public function __invoke(StoreProjectRequest $request): JsonResponse
    {
        $project = Project::create($request->validated());

        return new ProjectResource($project->load('jiraProjects:id,project_id,key'))
            ->response()
            ->setStatusCode(201);
    }
}
