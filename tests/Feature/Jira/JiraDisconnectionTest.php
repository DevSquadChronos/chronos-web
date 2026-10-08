<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

function disconnectUrl(string $organizationSlug, int $projectId): string
{
    return route('projects.jira.destroy', [
        'organization' => $organizationSlug,
        'project'      => $projectId,
    ]);
}

/** @return array{project: Project, connectionId: int} */
function connectedProject(Organization $organization, User $user, string $key = 'CHR'): array
{
    return $organization->run(function () use ($user, $key) {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $user->id]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_project_key'   => $key,
            'linked_by_user_id'  => $user->id,
        ]);

        return ['project' => $project, 'connectionId' => $connection->id];
    });
}

beforeEach(function () {
    Http::preventStrayRequests();
});

test('a user with ManageProjects disconnects the only connected project and the credentials are purged', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['project' => $project, 'connectionId' => $connectionId] = connectedProject($organization, $owner);

    actingAs($owner)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Jira project disconnected.');

    $organization->run(function () use ($project, $connectionId) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeFalse()
            ->and(JiraConnection::query()->whereKey($connectionId)->exists())->toBeFalse();
    });
});

test('disconnecting one project keeps the shared connection and the other project link', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['project' => $project, 'connectionId' => $connectionId] = connectedProject($organization, $owner);

    $otherProject = $organization->run(function () use ($owner, $connectionId) {
        $otherProject = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $otherProject->id,
            'jira_connection_id' => $connectionId,
            'jira_project_key'   => 'OTH',
            'linked_by_user_id'  => $owner->id,
        ]);

        return $otherProject;
    });

    actingAs($owner)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($project, $otherProject, $connectionId) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeFalse()
            ->and(ProjectJiraLink::query()->where('project_id', $otherProject->id)->exists())->toBeTrue()
            ->and(JiraConnection::query()->whereKey($connectionId)->exists())->toBeTrue();
    });
});

test('disconnecting a project that is not connected is a harmless no-op', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlashMissing('toast');

    actingAs($owner)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlashMissing('toast');

    $organization->run(function () {
        expect(ProjectJiraLink::query()->count())->toBe(0);
    });
});

test('disconnecting keeps the tasks already in the project and never calls Jira', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['project' => $project] = connectedProject($organization, $owner);

    $taskIds = $organization->run(
        fn() => Task::factory()->count(3)->create(['project_id' => $project->id])->pluck('id')->all()
    );

    actingAs($owner)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertRedirect();

    $organization->run(function () use ($project, $taskIds) {
        expect(Task::query()->where('project_id', $project->id)->pluck('id')->all())->toBe($taskIds);
    });

    Http::assertNothingSent();
});

test('the freed Jira project can be linked again after a disconnect', function () {
    Http::fake([
        '*/rest/api/3/project/*' => Http::response([
            'id'   => '10001',
            'key'  => 'CHR',
            'name' => 'Chronos',
        ]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_project_id'    => '10001',
            'jira_project_key'   => 'CHR',
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)->delete(disconnectUrl($organization->slug, $project->id))->assertRedirect();

    actingAs($owner)
        ->post(route('projects.jira.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'site'        => 'acme.atlassian.net',
            'email'       => 'ada@acme.com',
            'api_token'   => 'super-secret-token',
            'project_key' => 'CHR',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($project) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->sole()->jira_project_id)->toBe('10001');
    });
});

test('a member without ManageProjects cannot disconnect Jira', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['project' => $project, 'connectionId' => $connectionId] = connectedProject($organization, $owner);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertForbidden();

    $organization->run(function () use ($project, $connectionId) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeTrue()
            ->and(JiraConnection::query()->whereKey($connectionId)->exists())->toBeTrue();
    });
});

test('a user from another organization cannot disconnect this project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['project' => $project, 'connectionId' => $connectionId] = connectedProject($organization, $owner);

    $outsider = User::factory()->withOrganization()->create();

    actingAs($outsider)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertNotFound();

    $organization->run(function () use ($project, $connectionId) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeTrue()
            ->and(JiraConnection::query()->whereKey($connectionId)->exists())->toBeTrue();
    });
});

test('an archived project cannot be disconnected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['project' => $project, 'connectionId' => $connectionId] = connectedProject($organization, $owner);

    $organization->run(fn() => $project->archive());

    actingAs($owner)
        ->delete(disconnectUrl($organization->slug, $project->id))
        ->assertForbidden();

    $organization->run(function () use ($project, $connectionId) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeTrue()
            ->and(JiraConnection::query()->whereKey($connectionId)->exists())->toBeTrue();
    });
});
