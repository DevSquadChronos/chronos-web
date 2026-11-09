<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

/** @return array{0: User, 1: Organization, 2: JiraProject, 3: Project} */
function jiraLinkSetup(array $jiraProjectState = []): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$jiraProject, $project] = $organization->run(fn() => [
        JiraProject::factory()->for(JiraConnection::factory()->synced())->create(['key' => 'MOB', 'name' => 'Mobile app', ...$jiraProjectState]),
        Project::factory()->create(['name' => 'Chronos Redesign']),
    ]);

    return [$owner, $organization, $jiraProject, $project];
}

function linkJiraProjectRoute(Organization $organization, int $jiraProjectId): string
{
    return route('integrations.jira.projects.link', ['organization' => $organization->slug, 'jiraProject' => $jiraProjectId]);
}

test('the owner links a jira project to a chronos project', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraLinkSetup();

    actingAs($owner)
        ->from(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $project->id])
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MOB linked to Chronos Redesign']);

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBe($project->id);
});

test('changing the chronos project replaces the link', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraLinkSetup();

    $other = $organization->run(function () use ($jiraProject, $project) {
        $jiraProject->update(['project_id' => $project->id]);

        return Project::factory()->create(['name' => 'Billing']);
    });

    actingAs($owner)
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $other->id])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MOB linked to Billing']);

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBe($other->id);
});

test('a null project unlinks the jira project', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraLinkSetup();

    $organization->run(fn() => $jiraProject->update(['project_id' => $project->id]));

    actingAs($owner)
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => null])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MOB unlinked']);

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBeNull();
});

test('linking clears the new mark and unlinking leaves it as it was', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraLinkSetup(['is_new' => true]);

    $other = $organization->run(fn() => JiraProject::factory()->for($jiraProject->jiraConnection)->newlySynced()->create());

    actingAs($owner)->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $project->id])->assertRedirect();
    actingAs($owner)->put(linkJiraProjectRoute($organization, $other->id), ['project_id' => null])->assertRedirect();

    expect($organization->run(fn() => $jiraProject->refresh()->is_new))->toBeFalse()
        ->and($organization->run(fn() => $other->refresh()->is_new))->toBeTrue();
});

test('an archived chronos project can be linked', function (): void {
    [$owner, $organization, $jiraProject] = jiraLinkSetup();

    $archived = $organization->run(fn() => Project::factory()->archived()->create());

    actingAs($owner)
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $archived->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBe($archived->id);
});

test('the google calendar system project cannot be linked', function (): void {
    [$owner, $organization, $jiraProject] = jiraLinkSetup();

    $calendarProject = $organization->run(fn() => Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]));

    actingAs($owner)
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $calendarProject->id])
        ->assertSessionHasErrors('project_id');

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBeNull();
});

test('two jira projects can link to the same chronos project', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraLinkSetup();

    $second = $organization->run(fn() => JiraProject::factory()->for($jiraProject->jiraConnection)->create());

    actingAs($owner)->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $project->id])->assertRedirect();
    actingAs($owner)->put(linkJiraProjectRoute($organization, $second->id), ['project_id' => $project->id])->assertRedirect();

    expect($organization->run(fn() => JiraProject::query()->where('project_id', $project->id)->count()))->toBe(2);
});

test('a workspace admin can link', function (): void {
    [, $organization, $jiraProject, $project] = jiraLinkSetup();

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $project->id])
        ->assertRedirect();

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBe($project->id);
});

test('managers and members are forbidden from linking', function (string $role): void {
    [, $organization, $jiraProject, $project] = jiraLinkSetup();

    actingAs(activeMemberOf($organization, $role))
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $project->id])
        ->assertForbidden();

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBeNull();
})->with([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER]);

test('an unknown chronos project is rejected', function (): void {
    [$owner, $organization, $jiraProject] = jiraLinkSetup();

    actingAs($owner)
        ->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => 999999])
        ->assertInvalid(['project_id' => 'Pick a Chronos project from this workspace.']);

    expect($organization->run(fn() => $jiraProject->refresh()->project_id))->toBeNull();
});

test('an unknown jira project is not found', function (): void {
    [$owner, $organization, , $project] = jiraLinkSetup();

    actingAs($owner)
        ->put(linkJiraProjectRoute($organization, 999999), ['project_id' => $project->id])
        ->assertNotFound();
});

test('linking creates the tasks and unlinking retires them without touching time entries', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraLinkSetup();

    $jiraTask = $organization->run(fn() => JiraTask::factory()->for($jiraProject)->create(['key' => 'MOB-1', 'name' => 'Login screen']));

    actingAs($owner)->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => $project->id])->assertRedirect();

    [$task, $snapshot] = $organization->run(function () use ($project, $jiraTask) {
        $task = Task::query()->sole();

        expect($task->project_id)->toBe($project->id)
            ->and($task->jira_task_id)->toBe($jiraTask->id)
            ->and($task->title)->toBe('Login screen');

        TimeEntry::factory()->forTask($task)->create();

        return [$task, TimeEntry::query()->get(['id', 'task_id', 'project_id', 'tracked_seconds'])->toArray()];
    });

    actingAs($owner)->put(linkJiraProjectRoute($organization, $jiraProject->id), ['project_id' => null])->assertRedirect();

    $organization->run(function () use ($task, $snapshot): void {
        expect($task->refresh()->jira_task_id)->toBeNull()
            ->and(TimeEntry::query()->get(['id', 'task_id', 'project_id', 'tracked_seconds'])->toArray())->toBe($snapshot);
    });
});
