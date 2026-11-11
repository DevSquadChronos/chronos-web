<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('each organization sees only its own jira connection', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $ownerB        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = $ownerB->currentOrganization;

    $organizationA->run(fn() => JiraProject::factory()->for(JiraConnection::factory()->state(['connected_by_user_id' => $ownerA->id]))->create());

    actingAs($ownerA)
        ->get(route('integrations.index', ['organization' => $organizationA->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', true));

    actingAs($ownerB)
        ->get(route('integrations.index', ['organization' => $organizationB->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', false));

    actingAs($ownerB)
        ->get(route('integrations.jira.show', ['organization' => $organizationB->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jira', null)->where('jiraProjects', []));
});

test("an owner of one organization gets a 404 on another organization's jira routes", function (string $method, string $routeName): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    $organizationB->run(fn() => JiraConnection::factory()->create());

    actingAs($ownerA)
        ->{$method}(route($routeName, ['organization' => $organizationB->slug]), ['site' => 'devsquad.atlassian.net'])
        ->assertNotFound();

    expect($organizationB->run(fn() => JiraConnection::query()->count()))->toBe(1);
})->with([
    ['get', 'integrations.index'],
    ['get', 'integrations.jira.show'],
    ['post', 'integrations.jira.connect'],
    ['get', 'integrations.jira.callback'],
    ['post', 'integrations.jira.sync'],
    ['delete', 'integrations.jira.destroy'],
]);

test("linking refuses another organization's jira project and chronos project", function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    [$jiraProjectA, $projectA] = $organizationA->run(fn() => [JiraProject::factory()->create(), Project::factory()->create()]);
    [$jiraProjectB, $projectB] = $organizationB->run(fn() => [JiraProject::factory()->create(), Project::factory()->create()]);

    actingAs($ownerA)
        ->put(route('integrations.jira.projects.link', ['organization' => $organizationA->slug, 'jiraProject' => $jiraProjectB->id]), ['project_id' => $projectA->id])
        ->assertNotFound();

    actingAs($ownerA)
        ->put(route('integrations.jira.projects.link', ['organization' => $organizationA->slug, 'jiraProject' => $jiraProjectA->id]), ['project_id' => $projectB->id])
        ->assertInvalid(['project_id']);

    expect($organizationA->run(fn() => $jiraProjectA->refresh()->project_id))->toBeNull()
        ->and($organizationB->run(fn() => $jiraProjectB->refresh()->project_id))->toBeNull();
});

test('each organization sees only its own api key', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $ownerB        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = $ownerB->currentOrganization;

    $organizationA->run(fn() => OrganizationApiKey::factory()->create(['connected_by_user_id' => $ownerA->id]));

    actingAs($ownerB)
        ->get(route('integrations.index', ['organization' => $organizationB->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('externalApi', null));

    actingAs($ownerB)
        ->put(route('integrations.external-api.update', ['organization' => $organizationB->slug]))
        ->assertNotFound();
});

test("an owner of one organization gets a 404 on another organization's api key routes", function (string $method, string $routeName): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    $apiKey = $organizationB->run(fn() => OrganizationApiKey::factory()->create());

    actingAs($ownerA)
        ->{$method}(route($routeName, ['organization' => $organizationB->slug]))
        ->assertNotFound();

    expect($organizationB->run(fn() => OrganizationApiKey::query()->sole()->key_hash))->toBe($apiKey->key_hash);
})->with([
    ['post', 'integrations.external-api.store'],
    ['put', 'integrations.external-api.update'],
    ['delete', 'integrations.external-api.destroy'],
]);

test("one organization's api key never opens another organization", function (): void {
    $organizationA = Organization::factory()->create();
    $organizationB = Organization::factory()->create();
    $plainTextKey  = OrganizationApiKey::generateKey();

    $organizationA->run(fn() => OrganizationApiKey::factory()->withKey($plainTextKey)->create());

    $apiKey = OrganizationApiKey::query()->withoutGlobalScopes()->where('key_hash', OrganizationApiKey::hashKey($plainTextKey))->sole();

    expect($apiKey->organization_id)->toBe($organizationA->id)->not->toBe($organizationB->id);
});
