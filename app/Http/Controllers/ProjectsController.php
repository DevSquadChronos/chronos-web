<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\Projects\IndexRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProjectsController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request): Response
    {
        $this->authorize('viewAny', Project::class);

        $filters = $request->filters();

        return Inertia::render('projects', [
            'projects' => Project::query()
                ->forProjectsListing($filters['search'], $filters['sort'])
                ->paginate(15, ['*'], 'page')
                ->onEachSide(1)
                ->through(fn(Project $project) => new ProjectResource($project)->resolve())
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        Project::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project created.')]);

        return back();
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project updated.')]);

        return back();
    }
}
