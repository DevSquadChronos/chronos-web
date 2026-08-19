<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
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

        $activeFilters   = $request->activeFilters();
        $archivedFilters = $request->archivedFilters();

        return Inertia::render('projects', [
            'activeProjects' => Project::query()
                ->forProjectsListing(ProjectStatus::Active, $activeFilters['search'], $activeFilters['sort'])
                ->paginate(15, ['*'], 'activePage')
                ->onEachSide(1)
                ->through(fn(Project $project) => new ProjectResource($project)->resolve())
                ->withQueryString(),
            'activeFilters'    => $activeFilters,
            'archivedProjects' => Project::query()
                ->forProjectsListing(ProjectStatus::Archived, $archivedFilters['search'], $archivedFilters['sort'])
                ->paginate(15, ['*'], 'archivedPage')
                ->onEachSide(1)
                ->through(fn(Project $project) => new ProjectResource($project)->resolve())
                ->withQueryString(),
            'archivedFilters' => $archivedFilters,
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

    public function archive(Project $project): RedirectResponse
    {
        $this->authorize('archive', $project);

        $project->archive();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project archived.')]);

        return back();
    }

    public function restore(Project $project): RedirectResponse
    {
        $this->authorize('restore', $project);

        $project->restore();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project restored.')]);

        return back();
    }
}
