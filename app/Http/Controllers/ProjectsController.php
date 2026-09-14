<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\ListProjectMembers;
use App\Actions\Projects\ListProjectTasks;
use App\Http\Requests\Projects\IndexRequest;
use App\Http\Requests\Projects\ShowRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\AvailableMemberResource;
use App\Http\Resources\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProjectsController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request): Response
    {
        $this->authorize('viewAny', Project::class);

        $filters = $request->filters();

        /** @var Organization $organization */
        $organization = tenant();

        $projects = Project::query()
            ->forProjectsListing($request->tab(), $filters['search'], $filters['sort'], $request->members())
            ->paginate(15)
            ->onEachSide(1)
            ->withQueryString();

        $this->attachMemberPreviews($projects->items());

        return Inertia::render('projects', [
            'projects'      => $projects->through(fn(Project $project) => new ProjectResource($project)->resolve()),
            'filters'       => $filters,
            'counts'        => $this->statusCounts(),
            'memberOptions' => $this->memberOptions($organization),
        ]);
    }

    /** @return array{all: int, active: int, archived: int} */
    private function statusCounts(): array
    {
        /** @var object{total: int, active: int} $row */
        $row = Project::query()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when archived_at is null then 1 else 0 end) as active')
            ->first();

        $total  = (int) $row->total;
        $active = (int) $row->active;

        return ['all' => $total, 'active' => $active, 'archived' => $total - $active];
    }

    /** @return array<int, array{value: string, label: string, avatar: ?string}> */
    private function memberOptions(Organization $organization): array
    {
        return $organization->users()
            ->wherePivotNull('deactivated_at')
            ->orderBy('name')
            ->get()
            ->map(fn(User $user) => [
                'value'  => (string) $user->id,
                'label'  => $user->name,
                'avatar' => $user->avatar,
            ])
            ->all();
    }

    /**
     * Each project's first few members need `users` rows — the central
     * connection's table, never joinable from the tenant-scoped
     * `project_user` query (Constitution Principle IV). Hydrated here in one
     * batched central-connection query instead of N+1 lookups.
     *
     * @param array<int, Project> $projects
     */
    private function attachMemberPreviews(array $projects, int $previewLimit = 5): void
    {
        $projectIds = collect($projects)->pluck('id')->all();

        if ($projectIds === []) {
            return;
        }

        /** @var Collection<int, Collection<int, object{project_id: int, user_id: int}>> $membersByProject */
        $membersByProject = DB::table('project_user')
            ->whereIn('project_id', $projectIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['project_id', 'user_id'])
            ->groupBy('project_id');

        $previewUserIds = $membersByProject
            ->flatMap(fn(Collection $rows) => $rows->take($previewLimit)->pluck('user_id'))
            ->unique()
            ->values()
            ->all();

        if ($previewUserIds === []) {
            return;
        }

        $users = User::query()->whereIn('id', $previewUserIds)->get(['id', 'name', 'avatar'])->keyBy('id');

        foreach ($projects as $project) {
            /** @var Collection<int, object{project_id: int, user_id: int}> $rows */
            $rows = $membersByProject->get($project->id, collect());

            $project->setAttribute(
                'members_preview',
                $rows->take($previewLimit)
                    ->map(fn(object $row) => $users->get($row->user_id))
                    ->filter()
                    ->values()
                    ->all()
            );
        }
    }

    public function show(
        ShowRequest $request,
        Project $project,
        ListProjectMembers $listProjectMembers,
        ListProjectTasks $listProjectTasks
    ): Response {
        $this->authorize('view', $project);

        /** @var Organization $organization */
        $organization = tenant();

        $joinedAtByUserId = $project->memberJoinDates();
        $memberIds        = $joinedAtByUserId->keys()->all();

        return Inertia::render('projects/show', [
            'project'          => new ProjectResource($project)->resolve(),
            'members'          => $listProjectMembers->handle($joinedAtByUserId),
            'tasks'            => $listProjectTasks->handle($project),
            'availableMembers' => $organization->users()
                ->forAvailableProjectMembersListing($memberIds, $request->availableSearch())
                ->paginate(20, ['*'], 'availablePage')
                ->withQueryString()
                ->through(fn(User $user) => AvailableMemberResource::forUser($user)),
            'availableSearch'       => $request->availableSearch(),
            'canAddMembers'         => $request->user()->can('addMembers', $project),
            'canManageTasks'        => $request->user()->can('manageTasks', $project) && !$project->isArchived(),
            'canManageIntegrations' => $request->user()->can('manageIntegrations', $project),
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
