<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test("an mcp token never returns another organization's projects, people or time", function (): void {
    $ownerA        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $ownerB        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organizationA = $ownerA->currentOrganization;
    $organizationB = $ownerB->currentOrganization;

    $organizationA->run(fn() => Project::factory()->create(['name' => 'Alpha']));
    $organizationB->run(fn() => Project::factory()->create(['name' => 'Bravo']));

    userDashboardEntry($organizationA, $ownerA, CarbonImmutable::parse('2026-10-07 09:00', 'UTC'), 600);
    userDashboardEntry($organizationB, $ownerB, CarbonImmutable::parse('2026-10-07 09:00', 'UTC'), 3600);

    expect(array_column(mcpTool($ownerA, $organizationA, 'list-projects')['projects'], 'name'))->toContain('Alpha')->not->toContain('Bravo')
        ->and(array_column(mcpTool($ownerA, $organizationA, 'list-people')['people'], 'id'))->toBe([$ownerA->id])
        ->and(mcpTool($ownerA, $organizationA, 'tracked-time-report', ['period' => 'today'])['totals']['trackedSeconds'])->toBe(600);
});

test("an owner of one organization gets a 404 on another organization's mcp server", function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    mcpRequest($organizationB, mcpTokenFor($ownerA, $organizationA), 'tools/list')->assertNotFound();
});

test("a member of one organization gets a 404 on another organization's ai assistants page", function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    actingAs($ownerA)
        ->get(route('integrations.mcp.show', ['organization' => $organizationB->slug]))
        ->assertNotFound();
});

test('an unknown organization slug is a 404', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $token        = mcpTokenFor($owner, $organization);

    $this->postJson('/mcp/no-such-organization', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => "Bearer {$token}"])
        ->assertNotFound();
});
