<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Projects\AttachProjectMemberPreviews;
use App\Actions\Projects\ListProjectJiraTaskRows;
use App\Actions\Projects\ListProjectJiraTasks;
use App\Actions\Projects\ListProjectMembers;
use App\Actions\Projects\ListProjectTasks;
use App\Enums\ProjectStatus;
use App\Http\Requests\Projects\IndexRequest;
use App\Http\Requests\Projects\ShowRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\AvailableMemberResource;
use App\Http\Resources\ProjectResource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class ProjectsController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request, AttachProjectMemberPreviews $attachProjectMemberPreviews): Response
    {
        $this->authorize('viewAny', Project::class);

        /** @var Organization $organization */
        $organization = tenant();

        $tab = match ($request->validated('tab')) {
            'active'   => ProjectStatus::Active,
            'archived' => ProjectStatus::Archived,
            default    => null,
        };

        $members = $this->validMemberIds($organization, $request->validated('members'));
        $manager = $this->validManagerId($organization, $request->validated('manager'));

        $filters = [
            'tab'     => $request->validated('tab') ?? 'all',
            'search'  => $request->validated('search'),
            'members' => array_map(strval(...), $members),
            'manager' => $manager !== null ? (string) $manager : null,
        ];

        $projects = Project::query()
            ->forProjectsListing($tab, $filters['search'], $members, $manager)
            ->paginate(15)
            ->onEachSide(1)
            ->withQueryString();

        $attachProjectMemberPreviews->handle($projects->items());

        return Inertia::render('projects', [
            'projects'       => $projects->through(fn(Project $project) => new ProjectResource($project)->resolve()),
            'filters'        => $filters,
            'counts'         => $this->statusCounts($members, $manager),
            'memberOptions'  => $this->memberOptions($organization),
            'managerOptions' => fn() => $this->managerOptions($organization),
        ]);
    }

    /**
     * @param array<int, int> $memberIds
     * @return array{all: int, active: int, archived: int}
     */
    private function statusCounts(array $memberIds, ?int $managerId): array
    {
        /** @var object{total: int, active: int} $row */
        $row = Project::query()
            ->withoutCalendar()
            ->forMembers($memberIds)
            ->forManager($managerId)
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

    /** @return array<int, array{value: string, label: string, avatar: ?string}> */
    private function managerOptions(Organization $organization): array
    {
        return $this->activeManagers($organization)
            ->orderBy('name')
            ->get()
            ->map(fn(User $user) => [
                'value'  => (string) $user->id,
                'label'  => $user->name,
                'avatar' => $user->avatar,
            ])
            ->all();
    }

    private function validManagerId(Organization $organization, mixed $manager): ?int
    {
        if (!is_numeric($manager) || !$this->activeManagers($organization)->where('users.id', (int) $manager)->exists()) {
            return null;
        }

        return (int) $manager;
    }

    /** @return BelongsToMany<User, Organization, OrganizationUser, 'pivot'> */
    private function activeManagers(Organization $organization): BelongsToMany
    {
        return $organization->users()
            ->wherePivotNull('deactivated_at')
            ->wherePivotIn('role_id', Role::query()->select('id')->where('slug', DefaultOrganizationRoles::MANAGER));
    }

    /** @return array<int, int> */
    private function validMemberIds(Organization $organization, mixed $members): array
    {
        if (!is_array($members)) {
            return [];
        }

        $organizationMemberIds = $organization->users()->pluck('users.id')->all();

        return collect($members)
            ->filter(fn($member) => is_numeric($member))
            ->map(fn($member) => (int) $member)
            ->filter(fn(int $member) => in_array($member, $organizationMemberIds, true))
            ->unique()
            ->values()
            ->all();
    }

    public function show(
        ShowRequest $request,
        Project $project,
        ListProjectMembers $listProjectMembers,
        ListProjectTasks $listProjectTasks,
        ListProjectJiraTasks $listProjectJiraTasks,
        ListProjectJiraTaskRows $listProjectJiraTaskRows
    ): Response {
        $this->authorize('view', $project);

        /** @var Organization $organization */
        $organization = tenant();

        $isJiraResolved = false;
        $jiraTabs       = null;
        $jira           = function () use (&$isJiraResolved, &$jiraTabs, $listProjectJiraTasks, $project, $request): ?array {
            if (!$isJiraResolved) {
                $jiraTabs       = $listProjectJiraTasks->handle($project, $request->jiraSprint());
                $isJiraResolved = true;
            }

            return $jiraTabs;
        };

        $joinedAtByUserId = $project->memberJoinDates();
        $memberIds        = $joinedAtByUserId->keys()->all();
        $roles            = Role::query()->get()->keyBy('id');

        return Inertia::render('projects/show', [
            'project'      => new ProjectResource($project)->resolve(),
            'members'      => $listProjectMembers->handle($joinedAtByUserId, $roles),
            'chronosTasks' => $listProjectTasks->handle($project),
            'jira'         => fn() => $jira(),
            'jiraSearch'   => $request->jiraSearch(),
            'jiraTasks'    => Inertia::scroll(fn() => ($tabs = $jira()) === null
                ? new LengthAwarePaginator([], 0, ListProjectJiraTaskRows::PER_PAGE)
                : $listProjectJiraTaskRows->handle($project, $tabs['selectedSprintId'], $request->jiraSearch()))->matchOn('data.id'),
            'canSyncJira'      => $request->user()->can('syncJira', $project),
            'availableMembers' => Inertia::scroll(
                fn() => $organization->users()
                    ->forAvailableProjectMembersListing($memberIds, $request->availableSearch())
                    ->paginate(20, ['*'], 'availablePage')
                    ->withQueryString()
                    ->through(fn(User $user) => AvailableMemberResource::forUser($user))
            )->matchOn('data.id'),
            'availableSearch' => $request->availableSearch(),
            'canAddMembers'   => $request->user()->can('addMembers', $project),
            'canManageTasks'  => $request->user()->can('manageTasks', $project) && !$project->isArchived(),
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
