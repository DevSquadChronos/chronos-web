<?php

declare(strict_types = 1);

use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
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
                ->has('tasks', 2)
                ->where('tasks.0.title', 'Newer task')
                ->where('tasks.0.description', 'Most recent work.')
                ->where('tasks.1.title', 'Older task')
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
        ->assertInertia(fn($page) => $page->has('tasks', 0));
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
                ->has('tasks', 20)
                ->where('tasks', fn($tasks) => collect($tasks)->every(fn($task) => is_int($task['id'])))
                ->missing('tasks.current_page')
                ->missing('tasks.last_page')
                ->missing('tasks.data')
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
                ->has('tasks', 1)
                ->where('tasks.0.title', 'Design the landing page')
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
            ->has('tasks', 1)
            ->where('tasks.0.title', 'Planned work')
            ->etc());
});

test('live jira tasks are listed with their key and retired ones are hidden', function (): void {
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
            ->has('tasks', 2)
            ->where('tasks.0.title', 'Login screen')
            ->where('tasks.0.jiraKey', 'MOB-1')
            ->where('tasks.1.title', 'Ordinary task')
            ->where('tasks.1.jiraKey', null));
});
