<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

dataset('integration pages', ['integrations.index', 'integrations.jira.show']);

test('each organization sees only its own jira connection', function (string $routeName) {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;

    $a->run(fn() => JiraConnection::factory()->create(['connected_by_user_id' => $ownerA->id]));

    actingAs($ownerA)
        ->get(route($routeName, ['organization' => $a->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', true));

    actingAs($ownerB)
        ->get(route($routeName, ['organization' => $ownerB->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', false));
})->with('integration pages');

test("an owner of one organization gets a 404 on another organization's integrations", function (string $routeName) {
    $ownerA = User::factory()->withOrganization()->create();
    $b      = User::factory()->withOrganization()->create()->currentOrganization;

    actingAs($ownerA)
        ->get(route($routeName, ['organization' => $b->slug]))
        ->assertNotFound();
})->with('integration pages');
