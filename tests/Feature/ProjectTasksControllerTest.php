<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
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
        ->and($task->assigneeIds())->toBe([]);
});

test('a task can be created with a description and multiple assignees who are project members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $memberOne = User::factory()->create(['current_organization_id' => $organization->id]);
    $memberTwo = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberOne, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($memberTwo, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($memberOne, $memberTwo) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberOne->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberTwo->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'        => 'Write the release notes',
            'description'  => 'Cover every shipped change.',
            'assignee_ids' => [$memberOne->id, $memberTwo->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->description)->toBe('Cover every shipped change.')
        ->and(collect($task->assigneeIds())->sort()->values()->all())
        ->toBe([$memberOne->id, $memberTwo->id]);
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
    $organization->users()->attach($outsider, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'        => 'Ship the feature',
            'assignee_ids' => [$outsider->id],
        ])
        ->assertSessionHasErrors('assignee_ids.0');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('a member of another project cannot be assigned', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherMember = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($otherMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($otherMember) {
        $project      = Project::factory()->create();
        $otherProject = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $otherProject->organization_id,
            'project_id'      => $otherProject->id,
            'user_id'         => $otherMember->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'        => 'Ship the feature',
            'assignee_ids' => [$otherMember->id],
        ])
        ->assertSessionHasErrors('assignee_ids.0');
});

test('an empty description and assignee list are stored as empty', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'        => 'Ship the feature',
            'description'  => '',
            'assignee_ids' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->description)->toBeNull()
        ->and($task->assigneeIds())->toBe([]);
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
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]); // has ManageMembers, not ManageProjects

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]); // has ManageProjects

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

test('a user with ManageProjects can create multiple tasks from a template payload', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [
                ['title' => 'Review new reports', 'description' => 'Check the backlog'],
                ['title' => 'Prioritize'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $tasks = $organization->run(fn() => Task::query()->where('project_id', $project->id)->orderBy('id')->get());

    expect($tasks)->toHaveCount(2)
        ->and($tasks[0]->title)->toBe('Review new reports')
        ->and($tasks[0]->description)->toBe('Check the backlog')
        ->and($tasks[0]->assigned_user_id)->toBeNull()
        ->and($tasks[1]->title)->toBe('Prioritize')
        ->and($tasks[1]->description)->toBeNull();
});

test('creating tasks from a template requires at least one task', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [],
        ])
        ->assertSessionHasErrors('tasks');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('creating tasks from a template rejects more than 200 tasks', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    $tasks = array_map(fn(int $index) => ['title' => "Task {$index}"], range(1, 201));

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => $tasks,
        ])
        ->assertSessionHasErrors('tasks');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('a blank title in a template task payload is rejected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [['title' => '']],
        ])
        ->assertSessionHasErrors('tasks.0.title');
});

test('tasks from a template cannot be added to an archived project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create());

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [['title' => 'Ship the feature']],
        ])
        ->assertSessionHasErrors('tasks');

    $taskCount = $organization->run(fn() => Task::query()->count());

    expect($taskCount)->toBe(0);
});

test('creating tasks from a template requires ManageProjects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($manager)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [['title' => 'Ship the feature']],
        ])
        ->assertForbidden();
});

test('tasks created from a template have no reference to the source template', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [['title' => 'Ship the feature']],
        ])
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->getAttributes())->not->toHaveKeys(['task_template_id', 'task_template_task_id']);
});

test('a user with ManageProjects can update a task', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$project, $task] = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return [$project, Task::factory()->create([
            'project_id'  => $project->id,
            'title'       => 'Original title',
            'description' => 'Original description',
        ])];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'        => 'Updated title',
            'description'  => 'Updated description',
            'assignee_ids' => [$member->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $task->fresh();

    expect($task->title)->toBe('Updated title')
        ->and($task->description)->toBe('Updated description')
        ->and($task->assigneeIds())->toBe([$member->id]);
});

test('updating a task replaces the full assignee set', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $memberOne = User::factory()->create(['current_organization_id' => $organization->id]);
    $memberTwo = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberOne, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($memberTwo, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$project, $task] = $organization->run(function () use ($memberOne, $memberTwo) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberOne->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberTwo->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $task = Task::factory()->create(['project_id' => $project->id]);
        $task->syncAssignees([$memberOne->id]);

        return [$project, $task];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'        => $task->title,
            'assignee_ids' => [$memberTwo->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($task->fresh()->assigneeIds())->toBe([$memberTwo->id]);
});

test('updating a task requires a title', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id, 'title' => 'Original title'])];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title' => '',
        ])
        ->assertSessionHasErrors('title');

    expect($task->fresh()->title)->toBe('Original title');
});

test('a task cannot be updated with an assignee who is not a project member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $outsider = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($outsider, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id])];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'        => 'Ship the feature',
            'assignee_ids' => [$outsider->id],
        ])
        ->assertSessionHasErrors('assignee_ids.0');
});

test('a task cannot be updated on an archived project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->archived()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id, 'title' => 'Original title'])];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title' => 'Updated title',
        ])
        ->assertSessionHasErrors('title');

    expect($task->fresh()->title)->toBe('Original title');
});

test('updating a task requires ManageProjects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id])];
    });

    actingAs($manager)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title' => 'Updated title',
        ])
        ->assertForbidden();
});

test('a task cannot be updated through a project it does not belong to', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$otherProject, $task] = $organization->run(function () {
        $project      = Project::factory()->create();
        $otherProject = Project::factory()->create();

        return [$otherProject, Task::factory()->create(['project_id' => $project->id, 'title' => 'Original title'])];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $otherProject->id, 'task' => $task->id]), [
            'title' => 'Updated title',
        ])
        ->assertForbidden();

    expect($task->fresh()->title)->toBe('Original title');
});

test('a task keeps an unchanged assignee even if they are no longer a project member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$project, $task] = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $task = Task::factory()->create(['project_id' => $project->id]);
        $task->syncAssignees([$member->id]);

        DB::table('project_user')->where('project_id', $project->id)->where('user_id', $member->id)->delete();

        return [$project, $task];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'        => 'Updated title',
            'assignee_ids' => [$member->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $task->fresh();

    expect($task->title)->toBe('Updated title')
        ->and($task->assigneeIds())->toBe([$member->id]);
});

test('a task can be unassigned by clearing assignee_ids', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$project, $task] = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $task = Task::factory()->create(['project_id' => $project->id]);
        $task->syncAssignees([$member->id]);

        return [$project, $task];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'        => $task->title,
            'assignee_ids' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($task->fresh()->assigneeIds())->toBe([]);
});

test('a user with ManageProjects can delete a task', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id])];
    });

    actingAs($owner)
        ->delete(route('projects.tasks.destroy', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $exists = $organization->run(fn() => Task::query()->whereKey($task->id)->exists());

    expect($exists)->toBeFalse();
});

test('a task cannot be deleted from an archived project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->archived()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id])];
    });

    actingAs($owner)
        ->delete(route('projects.tasks.destroy', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]))
        ->assertSessionHasErrors();

    $exists = $organization->run(fn() => Task::query()->whereKey($task->id)->exists());

    expect($exists)->toBeTrue();
});

test('deleting a task requires ManageProjects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id])];
    });

    actingAs($manager)
        ->delete(route('projects.tasks.destroy', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]))
        ->assertForbidden();

    $exists = $organization->run(fn() => Task::query()->whereKey($task->id)->exists());

    expect($exists)->toBeTrue();
});

test('a task cannot be deleted through a project it does not belong to', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$otherProject, $task] = $organization->run(function () {
        $project      = Project::factory()->create();
        $otherProject = Project::factory()->create();

        return [$otherProject, Task::factory()->create(['project_id' => $project->id])];
    });

    actingAs($owner)
        ->delete(route('projects.tasks.destroy', ['organization' => $organization->slug, 'project' => $otherProject->id, 'task' => $task->id]))
        ->assertForbidden();

    $exists = $organization->run(fn() => Task::query()->whereKey($task->id)->exists());

    expect($exists)->toBeTrue();
});

test('a task already assigned to a deactivated member still shows that assignee', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Gone Person']);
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

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'title'      => 'Half finished work',
        ]);
        $task->syncAssignees([$gone->id]);

        return $project;
    });

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('tasks.0.title', 'Half finished work')
                ->where('tasks.0.assignees.0.name', 'Gone Person')
                ->has('members', 0)
        );
});

test('a deactivated member cannot be assigned a new task', function () {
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
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'        => 'New work',
            'assignee_ids' => [$gone->id],
        ])
        ->assertSessionHasErrors('assignee_ids.0');

    $created = $organization->run(fn() => Task::query()->where('title', 'New work')->exists());

    expect($created)->toBeFalse();
});

test('an existing task cannot be reassigned to a deactivated member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$project, $task] = $organization->run(function () use ($gone) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $gone->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return [$project, Task::factory()->create(['project_id' => $project->id, 'title' => 'Work'])];
    });

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'        => 'Work',
            'assignee_ids' => [$gone->id],
        ])
        ->assertSessionHasErrors('assignee_ids.0');
});
