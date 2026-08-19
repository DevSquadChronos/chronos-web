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
                ->has('availableMembers', 1)
                ->where('availableMembers.0.email', $notOnProject->email)
        );
});
