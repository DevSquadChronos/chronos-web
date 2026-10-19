<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ListProjectsRequest;
use App\Http\Resources\Api\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class ProjectsController
{
    public function __invoke(ListProjectsRequest $request, Organization $organization): JsonResponse
    {
        $projects = Project::query()
            ->liveForMember($request->user()->id)
            ->select(['projects.id', 'projects.name'])
            ->orderBy('projects.name')
            ->get();

        return response()->json([
            'projects' => ProjectResource::collection($projects),
        ]);
    }
}
