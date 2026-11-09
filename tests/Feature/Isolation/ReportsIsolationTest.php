<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('reports never mix two organizations', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $organizationB->run(fn() => Role::factory()->create(['name' => 'Secret Role', 'slug' => 'secret-role']));
    $devB = reportsMember($organizationB, 'Bruno Dev');

    userDashboardEntry($organizationB, $devB, CarbonImmutable::parse('2026-10-21 10:00:00', 'UTC'), 600, ['project_id' => $projectB->id]);
    reportsMember($organizationA, 'Alice Dev');

    $props = reportsProps($ownerA, ['project' => [$projectB->id], 'team' => ['secret-role'], 'person' => [$devB->id]]);

    expect(reportsOfferedPeople($props))->toEqualCanonicalizing(['Olivia Owner', 'Alice Dev'])
        ->and(array_column($props['projectOptions'], 'label'))->toBe(['Apollo'])
        ->and(array_column($props['teamOptions'], 'value'))->not->toContain('secret-role')
        ->and(array_sum(array_column($props['teamOptions'], 'count')))->toBe(2)
        ->and($props['filters'])->toBe(['teams' => [], 'people' => [], 'projects' => []]);

    $organizationA->run(fn() => expect(Project::query()->whereKey($projectB->id)->exists())->toBeFalse());
});

test('a user of one organization cannot open the reports of another', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsUrl($ownerB->currentOrganization))
        ->assertNotFound();
});

test('manual time never includes another organization', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');
    $devA          = reportsMember($organizationA, 'Alice Dev');

    manualTimeAdded($organizationA, $devA, $projectA, 3600);
    manualTimeAdded($organizationB, $devB, $projectB, 7200);

    $summary = reportsSlot($ownerA, 'manualTimeSummary', ['tab' => 'manual-time', 'person' => [$devB->id], 'project' => [$projectB->id]]);

    expect(array_column($summary['rows'], 'name'))->toBe(['Alice Dev'])
        ->and($summary['totals']['manualSeconds'])->toBe(3600);
});

test('the edit log never includes another organization', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');
    $devA          = reportsMember($organizationA, 'Alice Dev');

    manualTimeAdded($organizationA, $devA, $projectA, 3600);
    manualTimeAdded($organizationB, $devB, $projectB, 7200);

    $log = reportsSlot($ownerA, 'manualEditLog', ['tab' => 'manual-time', 'person' => [$devB->id]]);

    expect(array_column($log['data'], 'person'))->toBe(['Alice Dev'])
        ->and($log['total'])->toBe(1);
});

test('the manual time exports never include another organization', function (string $export): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');

    manualTimeAdded($organizationA, reportsMember($organizationA, 'Alice Dev'), $projectA, 3600);
    manualTimeAdded($organizationB, $devB, $projectB, 7200);

    $rows = reportsCsvRows(actingAs($ownerA)->get(reportsExportUrl($organizationA, $export, ['person' => [$devB->id]])));

    expect(implode("\n", array_map(fn(array $row) => implode(',', $row), $rows)))->not->toContain('Bruno Dev')
        ->toContain('Alice Dev');

    actingAs($ownerA)->get(reportsExportUrl($organizationB, $export))->assertNotFound();
})->with(['summary', 'log']);
