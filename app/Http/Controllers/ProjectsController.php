<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\ListProjects;
use App\Enums\ProjectStatus;
use App\Http\Requests\Projects\IndexRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProjectsController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request, ListProjects $listProjects): Response
    {
        $this->authorize('viewAny', Project::class);

        $activeFilters   = $request->activeFilters();
        $archivedFilters = $request->archivedFilters();

        return Inertia::render('projects', [
            'activeProjects' => $listProjects->handle(
                ProjectStatus::Active,
                $activeFilters['search'],
                $activeFilters['sort'],
                'activePage'
            ),
            'activeFilters'    => $activeFilters,
            'archivedProjects' => $listProjects->handle(
                ProjectStatus::Archived,
                $archivedFilters['search'],
                $archivedFilters['sort'],
                'archivedPage'
            ),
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
