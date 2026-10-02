<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

function apiTokenUrl(string $organizationSlug, int $projectId): string
{
    return route('projects.jira.store', [
        'organization' => $organizationSlug,
        'project'      => $projectId,
    ]);
}

/** @return array<string, string> */
function apiTokenPayload(array $overrides = []): array
{
    return [
        'site'        => 'acme.atlassian.net',
        'email'       => 'ada@acme.com',
        'api_token'   => 'super-secret-token',
        'project_key' => 'CHR',
        ...$overrides,
    ];
}

function fakeJiraProjectLookup(array $response = [], int $status = 200): void
{
    Http::fake([
        '*/rest/api/3/project/*' => Http::response($response ?: [
            'id'   => '10001',
            'key'  => 'CHR',
            'name' => 'Chronos',
        ], $status),
    ]);
}

test('a user with ManageProjects connects Jira with a typed site, key and API token', function () {
    fakeJiraProjectLookup();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($owner, $project) {
        $connection = JiraConnection::query()->sole();
        $link       = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($connection->site_url)->toBe('https://acme.atlassian.net')
            ->and($connection->email)->toBe('ada@acme.com')
            ->and($connection->api_token)->toBe('super-secret-token')
            ->and($connection->connected_by_user_id)->toBe($owner->id)
            ->and($link->jira_project_id)->toBe('10001')
            ->and($link->jira_project_key)->toBe('CHR')
            ->and($link->jira_project_name)->toBe('Chronos');

        $raw = DB::table('jira_connections')->where('id', $connection->id)->sole();

        expect($raw->api_token)->not->toBe('super-secret-token');
    });

    Http::assertSent(fn(Request $request) => $request->url() === 'https://acme.atlassian.net/rest/api/3/project/CHR'
        && $request->hasHeader('Authorization', 'Basic ' . base64_encode('ada@acme.com:super-secret-token')));
});

test('the site is accepted with a scheme or a trailing slash and the key is upper-cased', function () {
    fakeJiraProjectLookup();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload([
            'site'        => 'https://ACME.atlassian.net/',
            'project_key' => 'chr',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(
        fn() => expect(JiraConnection::query()->sole()->site_url)->toBe('https://acme.atlassian.net')
    );

    Http::assertSent(
        fn(Request $request) => $request->url() === 'https://acme.atlassian.net/rest/api/3/project/CHR'
    );
});

test('rejected credentials show a clear error on the API token field', function () {
    fakeJiraProjectLookup(['errorMessages' => ['Unauthorized']], 401);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasErrors([
            'api_token' => 'Jira rejected those credentials. Check the email and API token, then try again.',
        ]);

    $organization->run(fn() => expect(JiraConnection::query()->count())->toBe(0));
});

test('an unknown project key shows a clear error on the key field', function () {
    fakeJiraProjectLookup(['errorMessages' => ['No project could be found']], 404);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasErrors([
            'project_key' => 'No Jira project with the key CHR is visible to this account.',
        ]);

    $organization->run(fn() => expect(JiraConnection::query()->count())->toBe(0));
});

test('a successful response without a usable project payload is rejected', function () {
    fakeJiraProjectLookup(['key' => 'CHR']);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasErrors([
            'project_key' => 'No Jira project with the key CHR is visible to this account.',
        ]);

    $organization->run(fn() => expect(JiraConnection::query()->count())->toBe(0));
});

test('an unreachable Jira site shows a clear error on the site field', function () {
    Http::fake(['*/rest/api/3/project/*' => Http::failedConnection()]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasErrors([
            'site' => "We couldn't reach acme.atlassian.net. Check the Jira site address and try again.",
        ]);

    $organization->run(fn() => expect(JiraConnection::query()->count())->toBe(0));
});

test('a Jira project already connected to another project is rejected', function () {
    fakeJiraProjectLookup();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $target = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $taken      = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $taken->id,
            'jira_connection_id' => $connection->id,
            'jira_project_id'    => '10001',
            'linked_by_user_id'  => $owner->id,
        ]);

        return Project::factory()->create();
    });

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $target->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasErrors([
            'project_key' => 'That Jira project is already connected to another project.',
        ]);

    $organization->run(fn() => expect(ProjectJiraLink::query()->count())->toBe(1));
});

test('reconnecting the same project updates the link instead of duplicating it', function () {
    fakeJiraProjectLookup();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_project_id'    => '10001',
            'jira_project_name'  => 'Old Name',
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () {
        expect(ProjectJiraLink::query()->count())->toBe(1)
            ->and(ProjectJiraLink::query()->sole()->jira_project_name)->toBe('Chronos');
    });
});

test('a malformed site or project key is rejected before any call to Jira', function () {
    Http::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload([
            'site'        => 'not a host',
            'project_key' => '1CHR',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors(['site', 'project_key']);

    Http::assertNothingSent();
});

test('a user without ManageProjects cannot connect Jira', function () {
    Http::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($viewer)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertForbidden();

    Http::assertNothingSent();
});

test('an archived project cannot connect Jira', function () {
    Http::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->archived()->create());

    actingAs($owner)
        ->post(apiTokenUrl($organization->slug, $project->id), apiTokenPayload())
        ->assertForbidden();

    Http::assertNothingSent();
});
