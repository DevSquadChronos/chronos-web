<?php

declare(strict_types = 1);

use App\Actions\Jira\ListJiraBoards;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;

use function Pest\Laravel\actingAs;

function projectSettingsUrl(string $organizationSlug, int $projectId): string
{
    return route('projects.settings.edit', ['organization' => $organizationSlug, 'project' => $projectId]);
}

test('a user with ManageProjects sees the project settings page as not connected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('projects/settings')
                ->where('project.name', 'Website Redesign')
                ->where('jira.status', 'not_connected')
                ->where('jira.linkedProject', null)
                ->where('canManageIntegrations', true)
        );
});

test('a project with a Jira link reports its connected state', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_project_key'   => 'DTT',
            'jira_project_name'  => 'DevSquad Time Tracker',
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('jira.status', 'connected')
                ->where('jira.linkedProject.key', 'DTT')
                ->where('jira.linkedProject.name', 'DevSquad Time Tracker')
                ->where('canManageIntegrations', true)
        );
});

test('a project without a Jira link never exposes the account email of a shared connection', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $linkedProject = Project::factory()->create();
        $connection    = JiraConnection::factory()->create([
            'connected_by_user_id' => $owner->id,
            'site_url'             => 'https://acme.atlassian.net',
            'email'                => 'ada@acme.com',
        ]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $linkedProject->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return Project::factory()->create();
    });

    actingAs($owner)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('jira.status', 'not_connected')
                ->where('jira.email', null)
                ->where('jira.siteHost', 'acme.atlassian.net')
        );
});

test('viewing the settings page never touches the Jira connection', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $connectionId] = $organization->run(function () use ($owner) {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return [$project, $connection->id];
    });

    actingAs($owner)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertOk();

    $organization->run(function () use ($project, $connectionId) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeTrue()
            ->and(JiraConnection::query()->whereKey($connectionId)->exists())->toBeTrue();
    });
});

test('an archived project cannot manage integrations', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create());

    actingAs($owner)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('canManageIntegrations', false));
});

test('a user without ManageProjects cannot view the project settings page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($viewer)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertForbidden();
});

test('a full page load resolves the Jira boards', function () {
    Http::fake([
        '*/rest/agile/1.0/board*' => Http::response(['values' => [['id' => 1785, 'name' => 'HSP board']]]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->get(projectSettingsUrl($organization->slug, $project->id))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('jiraBoards.0.name', 'HSP board'));

    Http::assertSent(fn($request) => str_contains($request->url(), '/rest/agile/1.0/board'));
});

test('a jira-only partial reload does not resolve the Jira boards', function () {
    Http::fake([
        '*/rest/agile/1.0/board*' => Http::response(['values' => [['id' => 1785, 'name' => 'HSP board']]]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    $url = projectSettingsUrl($organization->slug, $project->id);

    // The Inertia asset version is only known once the middleware has run once.
    actingAs($owner)->get($url)->assertOk();

    $listJiraBoards = Mockery::mock(ListJiraBoards::class);
    $listJiraBoards->shouldNotReceive('handle');
    app()->instance(ListJiraBoards::class, $listJiraBoards);

    actingAs($owner)
        ->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Partial-Component' => 'projects/settings',
            'X-Inertia-Partial-Data'      => 'jira',
            'X-Inertia-Version'           => (string) Inertia::getVersion(),
        ])
        ->assertOk()
        ->assertJsonPath('component', 'projects/settings')
        ->assertJsonStructure(['props' => ['jira']])
        ->assertJsonMissingPath('props.jiraBoards');
});
