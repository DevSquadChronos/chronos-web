<?php

declare(strict_types = 1);

use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\TaskTemplateTask;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects sees the task templates page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        $withTasks = TaskTemplate::factory()->create(['name' => 'Bug Triage']);
        TaskTemplateTask::factory()->count(3)->create(['task_template_id' => $withTasks->id]);

        TaskTemplate::factory()->create(['name' => 'Onboarding Checklist']);
    });

    actingAs($owner)
        ->get(route('task-templates.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('task-templates')
                ->has('taskTemplates.data', 2)
                ->where('taskTemplates.data.0.name', 'Bug Triage')
                ->where('taskTemplates.data.0.taskCount', 3)
                ->where('taskTemplates.data.1.name', 'Onboarding Checklist')
                ->where('taskTemplates.data.1.taskCount', 0)
        );
});

test('a user without ManageProjects cannot view task templates', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->get(route('task-templates.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('task templates can be searched by name or description', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        TaskTemplate::factory()->create(['name' => 'Bug Triage', 'description' => 'Weekly bug review']);
        TaskTemplate::factory()->create(['name' => 'Onboarding Checklist', 'description' => 'New hire setup']);
    });

    actingAs($owner)
        ->get(route('task-templates.index', ['organization' => $organization->slug, 'search' => 'bug']))
        ->assertInertia(
            fn($page) => $page
                ->has('taskTemplates.data', 1)
                ->where('taskTemplates.data.0.name', 'Bug Triage')
        );
});

test('a user with ManageProjects can create a task template with tasks', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'        => 'Bug Triage',
            'description' => 'Weekly bug review',
            'tasks'       => [
                ['title' => 'Review new reports', 'description' => 'Check the backlog'],
                ['title' => 'Prioritize'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function (): void {
        $taskTemplate = TaskTemplate::query()->where('name', 'Bug Triage')->firstOrFail();

        $taskTemplateTasks = TaskTemplateTask::query()
            ->where('task_template_id', $taskTemplate->id)
            ->orderBy('id')
            ->get();

        expect($taskTemplate->description)->toBe('Weekly bug review')
            ->and($taskTemplateTasks)->toHaveCount(2)
            ->and($taskTemplateTasks[0]->title)->toBe('Review new reports')
            ->and($taskTemplateTasks[0]->description)->toBe('Check the backlog')
            ->and($taskTemplateTasks[1]->title)->toBe('Prioritize')
            ->and($taskTemplateTasks[1]->description)->toBeNull();
    });
});

test('a task blueprint with a blank title is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => '']],
        ])
        ->assertSessionHasErrors('tasks.0.title');
});

test('a user without ManageProjects cannot create a task template', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertForbidden();
});

test('a duplicate task template name is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasErrors('name');
});

test('a task template name longer than 50 characters is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => str_repeat('a', 51),
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => TaskTemplate::query()->count()))->toBe(0);
});

test('an updated task template name longer than 50 characters is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => str_repeat('a', 51),
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => TaskTemplate::query()->findOrFail($taskTemplate->id))->name)->toBe('Bug Triage');
});

test('a task template that already has a name longer than 50 characters can be saved without renaming it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $longName     = str_repeat('a', 80);

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => $longName]));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'        => $longName,
            'description' => 'Updated description',
            'tasks'       => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => TaskTemplate::query()->findOrFail($taskTemplate->id))->description)->toBe('Updated description');
});

test('a task template requires at least one task', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => 'Bug Triage',
            'tasks' => [],
        ])
        ->assertSessionHasErrors('tasks');
});

test('creating a task template does not create a real task', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasNoErrors();

    $organization->run(function (): void {
        expect(Task::query()->count())->toBe(0);
    });
});

test('a user with ManageProjects can view a task template and its tasks', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create([
            'name'        => 'Bug Triage',
            'description' => 'Weekly bug review',
        ]);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Review new reports',
            'description'      => 'Check the backlog',
        ]);
        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Prioritize',
            'description'      => null,
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->get(route('task-templates.show', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('task-templates/show')
                ->where('taskTemplate.name', 'Bug Triage')
                ->where('taskTemplate.description', 'Weekly bug review')
                ->has('tasks', 2)
                ->where('tasks.0.title', 'Review new reports')
                ->where('tasks.0.description', 'Check the backlog')
                ->where('tasks.1.title', 'Prioritize')
                ->where('tasks.1.description', null)
        );
});

test('a user without ManageProjects cannot view a task template', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create());

    actingAs($viewer)
        ->get(route('task-templates.show', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertForbidden();
});

test('a task template with no tasks shows an empty list', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create());

    actingAs($owner)
        ->get(route('task-templates.show', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('tasks', 0));
});

test('a task template name, description and tasks can be updated', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create([
            'name'        => 'Bug Triage',
            'description' => 'Old description',
        ]);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Old task',
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'        => 'Bug Triage v2',
            'description' => 'New description',
            'tasks'       => [
                ['title' => 'Review new reports', 'description' => 'Check the backlog'],
                ['title' => 'Prioritize'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($taskTemplate): void {
        $taskTemplate = TaskTemplate::query()->findOrFail($taskTemplate->id);

        $taskTemplateTasks = TaskTemplateTask::query()
            ->where('task_template_id', $taskTemplate->id)
            ->orderBy('id')
            ->get();

        expect($taskTemplate->name)->toBe('Bug Triage v2')
            ->and($taskTemplate->description)->toBe('New description')
            ->and($taskTemplateTasks)->toHaveCount(2)
            ->and($taskTemplateTasks[0]->title)->toBe('Review new reports')
            ->and($taskTemplateTasks[0]->description)->toBe('Check the backlog')
            ->and($taskTemplateTasks[1]->title)->toBe('Prioritize')
            ->and($taskTemplateTasks[1]->description)->toBeNull();
    });
});

test('a user without ManageProjects cannot update a task template', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Sneaky Rename',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertForbidden();

    expect($organization->run(fn() => TaskTemplate::query()->findOrFail($taskTemplate->id))->name)->toBe('Bug Triage');
});

test('an updated task template requires at least one task', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [],
        ])
        ->assertSessionHasErrors('tasks');
});

test('an updated task template name must be unique, ignoring itself', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        TaskTemplate::factory()->create(['name' => 'Onboarding Checklist']);

        return TaskTemplate::factory()->create(['name' => 'Bug Triage']);
    });

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Onboarding Checklist',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasErrors('name');
});

test('updating a task template does not create or modify any real tasks', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasNoErrors();

    $organization->run(function (): void {
        expect(Task::query()->count())->toBe(0);
    });
});

test('a user with ManageProjects can fetch edit data for a task template', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create(['name' => 'Bug Triage']);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Review new reports',
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->getJson(route('task-templates.edit', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertOk()
        ->assertJsonPath('taskTemplate.name', 'Bug Triage')
        ->assertJsonPath('tasks.0.title', 'Review new reports');
});

test('a user without ManageProjects cannot fetch edit data for a task template', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create());

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->getJson(route('task-templates.edit', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertForbidden();
});

test('an updated task template with a blank title is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => '']],
        ])
        ->assertSessionHasErrors('tasks.0.title');
});

test('a user with ManageProjects can delete a task template and its tasks', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create(['name' => 'Bug Triage']);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Review new reports',
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->delete(route('task-templates.destroy', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($taskTemplate): void {
        expect(TaskTemplate::query()->find($taskTemplate->id))->toBeNull()
            ->and(TaskTemplateTask::query()->where('task_template_id', $taskTemplate->id)->count())->toBe(0);
    });
});

test('a user without ManageProjects cannot delete a task template', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->delete(route('task-templates.destroy', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertForbidden();

    expect($organization->run(fn() => TaskTemplate::query()->findOrFail($taskTemplate->id))->name)->toBe('Bug Triage');
});

test('deleting a task template does not delete any real tasks', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create(['name' => 'Bug Triage']);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Review new reports',
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->delete(route('task-templates.destroy', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function (): void {
        expect(Task::query()->count())->toBe(0);
    });
});

test('a user with ManageProjects can list all task templates as options', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        $withTasks = TaskTemplate::factory()->create(['name' => 'Bug Triage']);
        TaskTemplateTask::factory()->count(2)->create(['task_template_id' => $withTasks->id]);

        TaskTemplate::factory()->create(['name' => 'Onboarding Checklist']);
    });

    actingAs($owner)
        ->getJson(route('task-templates.options', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertJsonPath('0.name', 'Bug Triage')
        ->assertJsonPath('0.taskCount', 2)
        ->assertJsonPath('1.name', 'Onboarding Checklist')
        ->assertJsonPath('1.taskCount', 0)
        ->assertJsonCount(2);
});

test('a user without ManageProjects cannot list task template options', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->getJson(route('task-templates.options', ['organization' => $organization->slug]))
        ->assertForbidden();
});
