<?php

declare(strict_types = 1);

use App\Models\TaskTemplate;
use App\Models\TaskTemplateTask;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects sees the task templates page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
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

test('a user without ManageProjects cannot view task templates', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($viewer)
        ->get(route('task-templates.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('task templates can be searched by name or description', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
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
