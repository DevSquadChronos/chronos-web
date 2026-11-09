<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $jiraProjectState
 *
 * @return array{0: User, 1: Organization, 2: JiraProject, 3: Project}
 */
function jiraRateSetup(array $jiraProjectState = []): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$jiraProject, $project] = $organization->run(fn() => [
        JiraProject::factory()->for(JiraConnection::factory()->synced())->create(['key' => 'MOB', 'name' => 'Mobile app', ...$jiraProjectState]),
        Project::factory()->create(),
    ]);

    return [$owner, $organization, $jiraProject, $project];
}

function jiraRateRoute(Organization $organization, int $jiraProjectId): string
{
    return route('integrations.jira.projects.rate', ['organization' => $organization->slug, 'jiraProject' => $jiraProjectId]);
}

test('the owner sets the hours per story point', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraRateSetup();

    $organization->run(fn() => $jiraProject->update(['project_id' => $project->id]));

    actingAs($owner)
        ->from(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->put(jiraRateRoute($organization, $jiraProject->id), ['hours_per_point' => 3.5])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Hours per story point updated.']);

    expect($organization->run(fn() => $jiraProject->refresh()->hours_per_point))->toBe(3.5);
});

test('updating the rate recomputes the estimate on linked tasks', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraRateSetup();

    $task = $organization->run(function () use ($jiraProject, $project) {
        $jiraProject->update(['project_id' => $project->id]);
        $jiraTask = JiraTask::factory()->for($jiraProject)->estimated(4)->create();

        return Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);
    });

    actingAs($owner)->put(jiraRateRoute($organization, $jiraProject->id), ['hours_per_point' => 2])->assertRedirect();

    expect($organization->run(fn() => $task->refresh()->estimate_seconds))->toBe(4 * 2 * 3600);
});

test('a null rate clears it', function (): void {
    [$owner, $organization, $jiraProject, $project] = jiraRateSetup();

    $organization->run(fn() => $jiraProject->update(['project_id' => $project->id, 'hours_per_point' => 5]));

    actingAs($owner)->put(jiraRateRoute($organization, $jiraProject->id), ['hours_per_point' => null])->assertRedirect();

    expect($organization->run(fn() => $jiraProject->refresh()->hours_per_point))->toBeNull();
});

test('a workspace admin can set the rate', function (): void {
    [, $organization, $jiraProject] = jiraRateSetup();

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->put(jiraRateRoute($organization, $jiraProject->id), ['hours_per_point' => 3])
        ->assertRedirect();

    expect($organization->run(fn() => $jiraProject->refresh()->hours_per_point))->toBe(3.0);
});

test('managers and members are forbidden from setting the rate', function (string $role): void {
    [, $organization, $jiraProject] = jiraRateSetup();

    actingAs(activeMemberOf($organization, $role))
        ->put(jiraRateRoute($organization, $jiraProject->id), ['hours_per_point' => 3])
        ->assertForbidden();

    expect($organization->run(fn() => $jiraProject->refresh()->hours_per_point))->toBeNull();
})->with([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER]);

test('the rate must be a positive number', function (mixed $value): void {
    [$owner, $organization, $jiraProject] = jiraRateSetup();

    actingAs($owner)
        ->put(jiraRateRoute($organization, $jiraProject->id), ['hours_per_point' => $value])
        ->assertInvalid(['hours_per_point']);
})->with([0, -1, 'abc']);
