<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\ListAvailableMembers;
use App\Actions\Projects\ListProjectMembers;
use App\Actions\Projects\ListProjects;
use App\Actions\Projects\ListProjectTasks;
use App\Enums\ProjectStatus;
use App\Http\Requests\Projects\IndexRequest;
use App\Http\Requests\Projects\ShowRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Organization;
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

    public function show(
        ShowRequest $request,
        Project $project,
        ListProjectMembers $listProjectMembers,
        ListAvailableMembers $listAvailableMembers,
        ListProjectTasks $listProjectTasks
    ): Response {
        $this->authorize('view', $project);

        /** @var Organization $organization */
        $organization = tenant();

        return Inertia::render('projects/show', [
            'project'          => new ProjectResource($project)->resolve(),
            'members'          => $listProjectMembers->handle($project),
            'tasks'            => $listProjectTasks->handle($project),
            'availableMembers' => $listAvailableMembers->handle($organization, $project, $request->availableSearch()),
            'availableSearch'  => $request->availableSearch(),
            'canAddMembers'    => $request->user()->can('update', $project),
            'canManageTasks'   => $request->user()->can('update', $project) && !$project->isArchived(),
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
}
