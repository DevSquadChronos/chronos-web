<?php

declare(strict_types = 1);

use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects can create a task with only a title', function (): void {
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
        ->and($task->description)->toBeNull();
});

test('a task can be created with a description', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'       => 'Write the release notes',
            'description' => 'Cover every shipped change.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->description)->toBe('Cover every shipped change.');
});

test('a task requires a title', function (): void {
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

test('an empty description is stored as null', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'title'       => 'Ship the feature',
            'description' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $organization->run(fn() => Task::query()->where('project_id', $project->id)->sole());

    expect($task->description)->toBeNull();
});

test('a task cannot be added to an archived project', function (): void {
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

test('creating a task requires ManageProjects', function (): void {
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

test('a user with ManageProjects can create multiple tasks from a template payload', function (): void {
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
        ->and($tasks[1]->title)->toBe('Prioritize')
        ->and($tasks[1]->description)->toBeNull();
});

test('creating tasks from a template requires at least one task', function (): void {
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

test('creating tasks from a template rejects more than 200 tasks', function (): void {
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

test('a blank title in a template task payload is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.tasks.storeFromTemplate', ['organization' => $organization->slug, 'project' => $project->id]), [
            'tasks' => [['title' => '']],
        ])
        ->assertSessionHasErrors('tasks.0.title');
});

test('tasks from a template cannot be added to an archived project', function (): void {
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

test('creating tasks from a template requires ManageProjects', function (): void {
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

test('tasks created from a template have no reference to the source template', function (): void {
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

test('a user with ManageProjects can update a task', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create([
            'project_id'  => $project->id,
            'title'       => 'Original title',
            'description' => 'Original description',
        ])];
    });

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id]), [
            'title'       => 'Updated title',
            'description' => 'Updated description',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $task = $task->fresh();

    expect($task->title)->toBe('Updated title')
        ->and($task->description)->toBe('Updated description');
});

test('updating a task requires a title', function (): void {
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

test('a task cannot be updated on an archived project', function (): void {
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

test('updating a task requires ManageProjects', function (): void {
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

test('a task cannot be updated through a project it does not belong to', function (): void {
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

test('a user with ManageProjects can delete a task', function (): void {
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

test('a task cannot be deleted from an archived project', function (): void {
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

test('deleting a task requires ManageProjects', function (): void {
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

test('a task cannot be deleted through a project it does not belong to', function (): void {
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

test('a jira task can be neither updated nor deleted', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task] = $organization->run(function () {
        $project  = Project::factory()->create();
        $jiraTask = JiraTask::factory()->for(JiraProject::factory()->linkedTo($project))->create(['name' => 'Login screen']);

        return [$project, Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id])];
    });

    $route = ['organization' => $organization->slug, 'project' => $project->id, 'task' => $task->id];

    actingAs($owner)->put(route('projects.tasks.update', $route), ['title' => 'Renamed'])->assertForbidden();
    actingAs($owner)->delete(route('projects.tasks.destroy', $route))->assertForbidden();

    expect($organization->run(fn() => $task->fresh()?->title))->toBe('Login screen');
});
