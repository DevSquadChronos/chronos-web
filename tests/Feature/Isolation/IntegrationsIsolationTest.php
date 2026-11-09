<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('each organization sees only its own jira connection', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;

    $a->run(fn() => JiraProject::factory()->for(JiraConnection::factory()->state(['connected_by_user_id' => $ownerA->id]))->create());

    actingAs($ownerA)
        ->get(route('integrations.index', ['organization' => $a->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', true));

    actingAs($ownerB)
        ->get(route('integrations.index', ['organization' => $b->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', false));

    actingAs($ownerB)
        ->get(route('integrations.jira.show', ['organization' => $b->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jira', null)->where('jiraProjects', []));
});

test("an owner of one organization gets a 404 on another organization's jira routes", function (string $method, string $routeName): void {
    $ownerA = User::factory()->withOrganization()->create();
    $b      = User::factory()->withOrganization()->create()->currentOrganization;

    $b->run(fn() => JiraConnection::factory()->create());

    actingAs($ownerA)
        ->{$method}(route($routeName, ['organization' => $b->slug]), ['site' => 'devsquad.atlassian.net'])
        ->assertNotFound();

    expect($b->run(fn() => JiraConnection::query()->count()))->toBe(1);
})->with([
    ['get', 'integrations.index'],
    ['get', 'integrations.jira.show'],
    ['post', 'integrations.jira.connect'],
    ['get', 'integrations.jira.callback'],
    ['post', 'integrations.jira.sync'],
    ['delete', 'integrations.jira.destroy'],
]);

test("linking refuses another organization's jira project and chronos project", function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = User::factory()->withOrganization()->create()->currentOrganization;

    [$jiraProjectA, $projectA] = $a->run(fn() => [JiraProject::factory()->create(), Project::factory()->create()]);
    [$jiraProjectB, $projectB] = $b->run(fn() => [JiraProject::factory()->create(), Project::factory()->create()]);

    actingAs($ownerA)
        ->put(route('integrations.jira.projects.link', ['organization' => $a->slug, 'jiraProject' => $jiraProjectB->id]), ['project_id' => $projectA->id])
        ->assertNotFound();

    actingAs($ownerA)
        ->put(route('integrations.jira.projects.link', ['organization' => $a->slug, 'jiraProject' => $jiraProjectA->id]), ['project_id' => $projectB->id])
        ->assertInvalid(['project_id']);

    expect($a->run(fn() => $jiraProjectA->refresh()->project_id))->toBeNull()
        ->and($b->run(fn() => $jiraProjectB->refresh()->project_id))->toBeNull();
});
