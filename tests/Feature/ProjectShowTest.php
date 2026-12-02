<?php

declare(strict_types = 1);

use App\Enums\JiraSprintState;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects can view a project and its members', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create(['name' => 'Website Redesign']);

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('projects/show')
                ->where('project.name', 'Website Redesign')
                ->missing('project.managers')
                ->missing('project.taskCount')
                ->missing('project.doneTaskCount')
                ->missing('project.progressPercent')
                ->has('members', 1)
                ->where('members.0.email', $member->email)
                ->where('members.0.role', 'Product Manager')
                ->where('canAddMembers', true)
                ->where('canManageTasks', true)
        );
});

test("a project member's role reflects their own organization, not another one they also belong to", function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherOrganization = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $otherOrganization->users()->attach($member, ['role_id' => $otherOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('members', 1)
                ->where('members.0.role', 'Product Manager')
        );
});

test('tasks cannot be managed on an archived project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create());

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('canAddMembers', true)
                ->where('canManageTasks', false)
        );
});

test('a user without ManageProjects cannot view a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($viewer)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertForbidden();
});

test('project tasks are listed newest first', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        $project = Project::factory()->create();

        Task::factory()->create([
            'project_id' => $project->id,
            'title'      => 'Older task',
            'created_at' => now()->subDay(),
        ]);

        Task::factory()->create([
            'project_id'  => $project->id,
            'title'       => 'Newer task',
            'description' => 'Most recent work.',
            'created_at'  => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('chronosTasks', 2)
                ->where('chronosTasks.0.title', 'Newer task')
                ->where('chronosTasks.0.description', 'Most recent work.')
                ->where('chronosTasks.1.title', 'Older task')
        );
});

test('tasks of another project are not listed', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        $project      = Project::factory()->create();
        $otherProject = Project::factory()->create();

        Task::factory()->create(['project_id' => $otherProject->id]);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('chronosTasks', 0));
});

test('all project tasks are returned without pagination', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        $project = Project::factory()->create();

        Task::factory()->count(20)->create(['project_id' => $project->id]);

        return $project;
    });

    $showUrl = route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]);

    actingAs($owner)
        ->get($showUrl)
        ->assertInertia(
            fn($page) => $page
                ->has('chronosTasks', 20)
                ->where('chronosTasks', fn($tasks) => collect($tasks)->every(fn($task) => is_int($task['id'])))
                ->missing('chronosTasks.current_page')
                ->missing('chronosTasks.last_page')
                ->missing('chronosTasks.data')
        );
});

test('a created task appears in the project task list immediately', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    $showUrl = route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]);

    actingAs($owner)
        ->from($showUrl)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title' => 'Design the landing page',
        ])
        ->assertRedirect($showUrl);

    actingAs($owner)
        ->get($showUrl)
        ->assertInertia(
            fn($page) => $page
                ->has('chronosTasks', 1)
                ->where('chronosTasks.0.title', 'Design the landing page')
        );
});

test('available members excludes members already on the project and supports search', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $onProject = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Ada Lovelace']);
    $organization->users()->attach($onProject, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $notOnProject = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Grace Hopper']);
    $organization->users()->attach($notOnProject, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($onProject) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $onProject->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', [
            'organization'    => $organization->slug,
            'project'         => $project->id,
            'availableSearch' => 'Grace',
        ]))
        ->assertInertia(
            fn($page) => $page
                ->has('availableMembers.data', 1)
                ->where('availableMembers.data.0.email', $notOnProject->email)
        );
});

test('available members are paginated', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    User::factory()->count(25)->create(['current_organization_id' => $organization->id])
        ->each(fn(User $member) => $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]));

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertInertia(
            fn($page) => $page
                ->has('availableMembers.data', 20)
                ->where('availableMembers.total', 26)
                ->where('availableMembers.last_page', 2)
        );
});

test('the available members picker omits deactivated members', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $active = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($active, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $gone = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('availableMembers.data', function ($members) use ($active, $gone) {
                    $ids = collect($members)->pluck('id');

                    return $ids->contains($active->id) && $ids->doesntContain($gone->id);
                })
        );
});

test('a project member who has been deactivated is no longer listed as a project member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($gone) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $gone->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('members', 0));

    $stillLinked = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->where('user_id', $gone->id)->exists()
    );

    expect($stillLinked)->toBeTrue();
});

test('a one-off task created from the Edit Time page is not listed on the project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function (): Project {
        $project = Project::factory()->create();

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Planned work']);
        Task::factory()->adHoc()->create(['project_id' => $project->id, 'title' => 'One-off work']);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->has('chronosTasks', 1)
            ->where('chronosTasks.0.title', 'Planned work')
            ->etc());
});

test('manual tasks are listed on their own and Jira tasks are not', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        $project  = Project::factory()->create();
        $jiraTask = JiraTask::factory()->for(JiraProject::factory()->linkedTo($project))->create(['key' => 'MOB-1', 'name' => 'Login screen']);

        Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id, 'created_at' => now()]);
        Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'title' => 'Done issue']);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Ordinary task', 'created_at' => now()->subDay()]);

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->has('chronosTasks', 1)
            ->where('chronosTasks.0.title', 'Ordinary task'));
});

test('the Jira section is absent when the organization has no Jira connection', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('jira', null)->where('jiraSync', null));
});

test('a project not linked to a Jira project gets the Jira section without tabs, rows or sync', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        JiraConnection::factory()->synced()->create();

        return Project::factory()->create();
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->where('jira.isLinked', false)
            ->where('jira.sprints', [])
            ->where('jiraSync', null)
            ->has('jiraTasks.data', 0));
});

/**
 * A linked project with an active, a future, an older and a last closed sprint, unsprinted issues and an epic.
 *
 * @return array{0: Organization, 1: Project}
 */
function projectWithJiraSprints(?Closure $extra = null): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($extra) {
        JiraConnection::factory()->synced()->create(['site' => 'https://Acme.atlassian.net/']);

        $project     = Project::factory()->create();
        $jiraProject = JiraProject::factory()->for(JiraConnection::query()->firstOrFail())->linkedTo($project)->create();
        $make        = fn() => JiraTask::factory()->for($jiraProject);

        $make()->inSprint('5', 'Sprint 5', now()->subDays(7), JiraSprintState::Active, now()->addDays(7))->create(['key' => 'DTT-1', 'jira_id' => '101', 'name' => 'Open in active', 'epic_name' => 'Reports']);
        $make()->inSprint('5', 'Sprint 5', now()->subDays(7), JiraSprintState::Active, now()->addDays(7))->completed()->create(['key' => 'DTT-2', 'jira_id' => '102', 'name' => 'Done in active']);
        $make()->inSprint('6', 'Sprint 6', now()->addDays(7), JiraSprintState::Future)->create(['key' => 'DTT-3', 'jira_id' => '103', 'name' => 'Planned']);
        $make()->inSprint('4', 'Sprint 4', now()->subDays(21), JiraSprintState::Closed, now()->subDays(7))->completed()->create(['key' => 'DTT-4', 'jira_id' => '104', 'name' => 'Shipped last sprint']);
        $make()->inSprint('3', 'Sprint 3', now()->subDays(35), JiraSprintState::Closed, now()->subDays(21))->completed()->create(['key' => 'DTT-5', 'jira_id' => '105', 'name' => 'Shipped long ago']);
        $make()->create(['key' => 'DTT-6', 'jira_id' => '106', 'name' => 'Nobody planned it']);
        $make()->epic()->create(['key' => 'DTT-7', 'jira_id' => '107', 'name' => 'Reports epic']);

        if ($extra instanceof Closure) {
            $extra($project, $jiraProject);
        }

        return $project;
    });

    return [$organization, $project];
}

/** @param array<string, mixed> $query */
function projectShowUrl(Organization $organization, Project $project, array $query = []): string
{
    return route('projects.show', ['organization' => $organization->slug, 'project' => $project->id, ...$query]);
}

test('Jira tabs are active, future, backlog, the last closed sprint, then epics, with their own counts', function (): void {
    [$organization, $project] = projectWithJiraSprints();

    actingAs($organization->users()->firstOrFail())
        ->get(projectShowUrl($organization, $project))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->has('jira.sprints', 5)
            ->where('jira.selectedSprintId', '5')
            ->where('jira.siteUrl', 'https://acme.atlassian.net')
            ->where('jira.sprints.0.id', '5')
            ->where('jira.sprints.0.name', 'Sprint 5')
            ->where('jira.sprints.0.state', 'active')
            ->where('jira.sprints.0.taskCount', 2)
            ->missing('jira.sprints.0.openCount')
            ->missing('jira.sprints.0.doneCount')
            ->where('jira.sprints.1.id', '6')
            ->where('jira.sprints.1.state', 'future')
            ->where('jira.sprints.1.taskCount', 1)
            ->where('jira.sprints.2.id', 'backlog')
            ->where('jira.sprints.2.state', 'backlog')
            ->where('jira.sprints.2.name', 'Backlog')
            ->where('jira.sprints.2.taskCount', 1)
            ->where('jira.sprints.3.id', '4')
            ->where('jira.sprints.3.state', 'closed')
            ->where('jira.sprints.3.taskCount', 1)
            ->where('jira.sprints.4.id', 'epics')
            ->where('jira.sprints.4.name', 'Epics')
            ->where('jira.sprints.4.state', 'epics')
            ->where('jira.sprints.4.taskCount', 1)
            ->missing('jira.sprints.0.tasks'));
});

test('the rows are those of the selected tab, the first one by default and when the tab is unknown', function (string $sprint, array $expectedKeys, string $expectedSelected): void {
    [$organization, $project] = projectWithJiraSprints();

    actingAs($organization->users()->firstOrFail())
        ->get(projectShowUrl($organization, $project, $sprint === '' ? [] : ['jiraSprint' => $sprint]))
        ->assertInertia(fn($page) => $page
            ->where('jira.selectedSprintId', $expectedSelected)
            ->where('jiraTasks.data', fn($rows) => collect($rows)->pluck('key')->all() === $expectedKeys));
})->with([
    'default'           => ['', ['DTT-2', 'DTT-1'], '5'],
    'the future sprint' => ['6', ['DTT-3'], '6'],
    'the backlog'       => ['backlog', ['DTT-6'], 'backlog'],
    'the last closed'   => ['4', ['DTT-4'], '4'],
    'the epics'         => ['epics', ['DTT-7'], 'epics'],
    'an older closed'   => ['3', ['DTT-2', 'DTT-1'], '5'],
    'an unknown sprint' => ['999', ['DTT-2', 'DTT-1'], '5'],
]);

test('the Backlog group is always present for a linked project and rows synced before sprint states land in it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        JiraConnection::factory()->synced()->create();

        $project = Project::factory()->create();

        JiraProject::factory()->for(JiraConnection::query()->firstOrFail())->linkedTo($project)->create();

        return $project;
    });

    $url = projectShowUrl($organization, $project);

    actingAs($owner)->get($url)->assertInertia(fn($page) => $page
        ->has('jira.sprints', 1)
        ->where('jira.sprints.0.id', 'backlog')
        ->where('jira.sprints.0.taskCount', 0)
        ->has('jiraTasks.data', 0));

    $organization->run(fn() => JiraTask::factory()->for(JiraProject::query()->firstOrFail())->create(['key' => 'DTT-1', 'sprint_jira_id' => '9', 'sprint_name' => 'Legacy sprint']));

    actingAs($owner)->get($url)->assertInertia(fn($page) => $page
        ->has('jira.sprints', 1)
        ->where('jira.sprints.0.taskCount', 1)
        ->where('jiraTasks.data.0.key', 'DTT-1'));
});

test('Jira rows never expose a per-task status and other projects are left out', function (): void {
    [$organization, $project] = projectWithJiraSprints(function (Project $project): void {
        $other = Project::factory()->create();

        JiraTask::factory()->for(JiraProject::factory()->for(JiraConnection::query()->firstOrFail())->linkedTo($other))->create(['key' => 'OTH-1']);
    });

    actingAs($organization->users()->firstOrFail())
        ->get(projectShowUrl($organization, $project))
        ->assertInertia(fn($page) => $page
            ->where('jira.sprints', fn($sprints) => collect($sprints)->sum('taskCount') === 6)
            ->where('jiraTasks.data', fn($rows) => collect($rows)->every(fn($row) => array_keys($row) === ['id', 'key', 'title', 'epicName', 'storyPoints', 'trackedSeconds'])
                && collect($rows)->pluck('key')->doesntContain('OTH-1'))
            ->where('jiraTasks.data.1.epicName', 'Reports'));
});

test('searching narrows the rows by key or title and leaves the tab counts alone', function (): void {
    [$organization, $project] = projectWithJiraSprints();
    $actingAs                 = fn() => actingAs($organization->users()->firstOrFail());

    $actingAs()->get(projectShowUrl($organization, $project, ['jiraSearch' => 'Done in']))
        ->assertInertia(fn($page) => $page
            ->where('jiraSearch', 'Done in')
            ->where('jiraTasks.data', fn($rows) => collect($rows)->pluck('key')->all() === ['DTT-2'])
            ->where('jira.sprints.0.taskCount', 2));

    $actingAs()->get(projectShowUrl($organization, $project, ['jiraSearch' => 'dtt-1']))
        ->assertInertia(fn($page) => $page->where('jiraTasks.data', fn($rows) => collect($rows)->pluck('key')->all() === ['DTT-1']));

    $actingAs()->get(projectShowUrl($organization, $project, ['jiraSearch' => '%']))
        ->assertInertia(fn($page) => $page->has('jiraTasks.data', 0));
});

test('Jira rows are paged 50 at a time without repeating or skipping one, and the pages add up to the tab count', function (): void {
    [$organization, $project] = projectWithJiraSprints(function (Project $project, JiraProject $jiraProject): void {
        foreach (range(1, 120) as $number) {
            JiraTask::factory()->for($jiraProject)->create(['key' => "BULK-{$number}", 'jira_id' => (string) (5000 + $number)]);
        }
    });

    $user = $organization->users()->firstOrFail();
    $keys = [];

    foreach ([1, 2, 3] as $page) {
        actingAs($user)
            ->get(projectShowUrl($organization, $project, ['jiraSprint' => 'backlog', 'jiraPage' => $page]))
            ->assertInertia(function ($inertia) use (&$keys, $page): void {
                $inertia->where('jira.sprints.2.taskCount', 121)
                    ->has('jiraTasks.data', $page === 3 ? 21 : 50);
                $keys = [...$keys, ...collect($inertia->toArray()['props']['jiraTasks']['data'])->pluck('key')->all()];
            });
    }

    expect($keys)->toHaveCount(121)->and(array_unique($keys))->toHaveCount(121);
});

test('the last sync time is the oldest of the linked Jira projects and empty while one never synced', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        JiraConnection::factory()->synced()->create();

        $project = Project::factory()->create();

        JiraProject::factory()->for(JiraConnection::query()->firstOrFail())->linkedTo($project)->syncedAt(now()->subHours(3)->startOfSecond())->create();
        JiraProject::factory()->for(JiraConnection::query()->firstOrFail())->linkedTo($project)->syncedAt(now()->subHour()->startOfSecond())->create();

        return $project;
    });

    $url = route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]);

    actingAs($owner)->get($url)->assertInertia(fn($page) => $page
        ->where('jiraSync.lastSyncedAt', now()->subHours(3)->startOfSecond()->toIso8601ZuluString()));

    $organization->run(fn() => JiraProject::factory()->for(JiraConnection::query()->firstOrFail())->linkedTo($project)->create());

    actingAs($owner)->get($url)->assertInertia(fn($page) => $page->where('jiraSync.lastSyncedAt', null));
});

test('tracked time is summed across members per task and ignores deleted entries', function (): void {
    [$organization, $project] = projectWithJiraSprints(function (Project $project): void {
        $planned = JiraTask::query()->where('key', 'DTT-3')->firstOrFail();
        $open    = JiraTask::query()->where('key', 'DTT-1')->firstOrFail();
        $linked  = Task::factory()->fromJira($open)->create(['project_id' => $project->id]);
        $future  = Task::factory()->fromJira($planned)->create(['project_id' => $project->id]);

        TimeEntry::factory()->forTask($linked)->forUser(1)->lasting(3600)->create();
        TimeEntry::factory()->forTask($linked)->forUser(2)->lasting(1800)->create();
        TimeEntry::factory()->forTask($linked)->forUser(3)->lasting(900)->create()->delete();
        TimeEntry::factory()->forTask($future)->forUser(1)->lasting(600)->create();
    });

    actingAs($organization->users()->firstOrFail())
        ->get(projectShowUrl($organization, $project))
        ->assertInertia(fn($page) => $page
            ->missing('jira.sprints.0.trackedSeconds')
            ->where('jiraTasks.data.1.key', 'DTT-1')
            ->where('jiraTasks.data.1.trackedSeconds', 5400)
            ->where('jiraTasks.data.0.trackedSeconds', 0)
            ->where('jiraTasks.data', fn($rows) => collect($rows)->sum('trackedSeconds') === 5400));
});

test('manual tasks show the time every member tracked on them', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        $project = Project::factory()->create();
        $task    = Task::factory()->create(['project_id' => $project->id]);

        TimeEntry::factory()->forTask($task)->forUser(1)->lasting(3600)->create();
        TimeEntry::factory()->forTask($task)->forUser(2)->lasting(120)->create();

        return $project;
    });

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertInertia(fn($page) => $page->where('chronosTasks.0.trackedSeconds', 3720));
});

test('canSyncJira follows the syncJira policy', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertInertia(fn($page) => $page->where('canSyncJira', true));

    $organization->run(fn() => $project->archive());

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertInertia(fn($page) => $page->where('canSyncJira', false));
});

test('a later page of Jira rows is a partial reload that skips the tabs, members and manual tasks', function (): void {
    [$organization, $project] = projectWithJiraSprints(function (Project $project, JiraProject $jiraProject): void {
        foreach (range(1, 60) as $number) {
            JiraTask::factory()->for($jiraProject)->create(['key' => "BULK-{$number}", 'jira_id' => (string) (5000 + $number)]);
        }
    });

    $queries = capturedQueries(function () use ($organization, $project): void {
        actingAs($organization->users()->firstOrFail())
            ->get(projectShowUrl($organization, $project, ['jiraSprint' => 'backlog', 'jiraPage' => 2]), [
                'X-Inertia'                   => 'true',
                'X-Inertia-Version'           => (string) app(HandleInertiaRequests::class)->version(request()),
                'X-Inertia-Partial-Component' => 'projects/show',
                'X-Inertia-Partial-Data'      => 'jiraTasks',
            ])
            ->assertOk()
            ->assertJsonPath('props.jiraTasks.data.0.key', 'BULK-10')
            ->assertJsonMissingPath('props.members')
            ->assertJsonMissingPath('props.jira');
    });

    expect(queriesTouching($queries, 'jira_connections'))->toBe(0)
        ->and(queriesTouching($queries, 'project_user'))->toBe(0);
});
