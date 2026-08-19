<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects can create a task with only a title', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title' => 'Design the landing page',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->title)->toBe('Design the landing page')
        ->and($task->description)->toBeNull()
        ->and($task->assigned_user_id)->toBeNull();
});

test('a task can be created with a description and an assignee who is a project member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'project_id' => $project->id,
            'user_id'    => $member->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'            => 'Write the release notes',
            'description'      => 'Cover every shipped change.',
            'assigned_user_id' => $member->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->description)->toBe('Cover every shipped change.')
        ->and($task->assigned_user_id)->toBe($member->id);
});

test('a task requires a title', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title' => '',
        ])
        ->assertSessionHasErrors('title');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('a workspace member who is not on the project cannot be assigned', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $outsider = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($outsider, ['role' => DefaultOrganizationRoles::MEMBER]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'            => 'Ship the feature',
            'assigned_user_id' => $outsider->id,
        ])
        ->assertSessionHasErrors('assigned_user_id');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('a member of another project cannot be assigned', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherMember = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($otherMember, ['role' => DefaultOrganizationRoles::MEMBER]);

    $project = $organization->run(function () use ($otherMember) {
        $project      = Project::factory()->create();
        $otherProject = Project::factory()->create();

        DB::table('project_user')->insert([
            'project_id' => $otherProject->id,
            'user_id'    => $otherMember->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'            => 'Ship the feature',
            'assigned_user_id' => $otherMember->id,
        ])
        ->assertSessionHasErrors('assigned_user_id');
});

test('an empty description and assignee are stored as null', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'            => 'Ship the feature',
            'description'      => '',
            'assigned_user_id' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->description)->toBeNull()
        ->and($task->assigned_user_id)->toBeNull();
});

test('a task cannot be added to an archived project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title' => 'Ship the feature',
        ])
        ->assertSessionHasErrors('title');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('creating a task requires ManageProjects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]); // has ManageMembers, not ManageProjects

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]); // has ManageProjects

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($manager)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title' => 'Ship the feature',
        ])
        ->assertForbidden();

    actingAs($admin)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title' => 'Ship the feature',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});
