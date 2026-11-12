<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Projects;

use App\Http\Requests\Api\External\Projects\ListProjectsRequest;
use App\Http\Resources\Api\External\ProjectResource;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectsController
{
    public function __invoke(ListProjectsRequest $request): AnonymousResourceCollection
    {
        $projects = Project::query()
            ->select(['id', 'name', 'archived_at'])
            ->with('jiraProjects:id,project_id,key')
            ->when($request->filled('search'), fn(Builder $query) => $query->where('name', 'like', '%' . addcslashes($request->string('search')->toString(), '\\%_') . '%'))
            ->when(!$request->boolean('include_archived', true), fn(Builder $query) => $query->active())
            ->orderBy('id')
            ->paginate($request->integer('limit', 200));

        return ProjectResource::collection($projects);
    }
}
