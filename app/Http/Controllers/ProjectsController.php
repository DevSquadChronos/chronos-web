<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\CountProjectsByStatus;
use App\Actions\Projects\ListProjects;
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

    public function index(
        IndexRequest $request,
        ListProjects $listProjects,
        CountProjectsByStatus $countProjectsByStatus
    ): Response {
        $this->authorize('viewAny', Project::class);

        $filters = $request->filters();

        return Inertia::render('projects', [
            'projects' => $listProjects->handle($filters['search'], $filters['sort'], $request->status()),
            'filters'  => $filters,
            'counts'   => $countProjectsByStatus->handle(),
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        Project::create($request->safe()->only(['name', 'description']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project created.')]);

        return back();
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($request->safe()->only(['name', 'description']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project updated.')]);

        return back();
    }
}
