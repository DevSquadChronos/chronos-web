<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

function updateRateUrl(string $organizationSlug, int $projectId): string
{
    return route('projects.jira.rate.update', [
        'organization' => $organizationSlug,
        'project'      => $projectId,
    ]);
}

function linkedProject(User $owner): Project
{
    return $owner->currentOrganization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });
}

test('a user with ManageProjects sets the hours-per-point rate', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = linkedProject($owner);

    actingAs($owner)
        ->put(updateRateUrl($organization->slug, $project->id), ['hours_per_point' => 3.5])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(
        ProjectJiraLink::query()->where('project_id', $project->id)->sole()->hours_per_point
    )->toBe(3.5));
});

test('clearing the rate falls back to the default', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = linkedProject($owner);

    actingAs($owner)
        ->put(updateRateUrl($organization->slug, $project->id), ['hours_per_point' => null])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(
        ProjectJiraLink::query()->where('project_id', $project->id)->sole()->hours_per_point
    )->toBeNull());
});

test('it rejects a non-numeric rate', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = linkedProject($owner);

    actingAs($owner)
        ->put(updateRateUrl($organization->slug, $project->id), ['hours_per_point' => 'nope'])
        ->assertSessionHasErrors('hours_per_point');
});

test('a user without ManageProjects cannot set the rate', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = linkedProject($owner);

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($viewer)
        ->put(updateRateUrl($organization->slug, $project->id), ['hours_per_point' => 2])
        ->assertForbidden();
});
