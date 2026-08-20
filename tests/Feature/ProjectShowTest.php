<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects can view a project and its members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create(['name' => 'Website Redesign']);

        DB::table('project_user')->insert([
            'project_id' => $project->id,
            'user_id'    => $member->id,
            'created_at' => now(),
            'updated_at' => now(),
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
                ->has('members', 1)
                ->where('members.0.email', $member->email)
                ->where('canAddMembers', true)
                ->where('canManageTasks', true)
        );
});

test('tasks cannot be managed on an archived project', function () {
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

test('a user without ManageProjects cannot view a project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role' => DefaultOrganizationRoles::MEMBER]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($viewer)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertForbidden();
});

test('available members excludes members already on the project and supports search', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $onProject = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Ada Lovelace']);
    $organization->users()->attach($onProject, ['role' => DefaultOrganizationRoles::MEMBER]);

    $notOnProject = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Grace Hopper']);
    $organization->users()->attach($notOnProject, ['role' => DefaultOrganizationRoles::MEMBER]);

    $project = $organization->run(function () use ($onProject) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'project_id' => $project->id,
            'user_id'    => $onProject->id,
            'created_at' => now(),
            'updated_at' => now(),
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

test('available members are paginated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    User::factory()->count(25)->create(['current_organization_id' => $organization->id])
        ->each(fn(User $member) => $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]));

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
