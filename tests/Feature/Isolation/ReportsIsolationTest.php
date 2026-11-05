<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('reports never mix two organizations', function () {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $secretRole    = $organizationB->run(fn() => Role::factory()->create(['name' => 'Secret Role', 'slug' => 'secret-role']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');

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

test('a user of one organization cannot open the reports of another', function () {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsUrl($ownerB->currentOrganization))
        ->assertNotFound();
});

test('hours by project never mixes two organizations', function () {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');

    reportsTrack($organizationA, $ownerA, $projectA, seconds: 3600);
    reportsTrack($organizationB, $ownerB, $projectB, seconds: 7200);
    reportsTrack($organizationB, $devB, $projectB, '2026-10-22 10:00:00', 7200);

    $section = reportsHoursByProject($ownerA, ['project' => [$projectB->id], 'person' => [$devB->id]]);

    expect(array_column($section['projects'], 'name'))->toBe(['Apollo'])
        ->and(array_column($section['people'], 'name'))->toBe(['Olivia Owner'])
        ->and($section['totalSeconds'])->toBe(3600)
        ->and($section['peopleCount'])->toBe(1);
});

test('the hours by project export never contains another organization', function () {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));

    reportsTrack($organizationA, $ownerA, $projectA, seconds: 3600);
    reportsTrack($organizationB, $ownerB, $projectB, seconds: 7200);

    $content = actingAs($ownerA)
        ->get(reportsHoursByProjectExportUrl($organizationA, ['project' => [$projectB->id], 'person' => [$ownerB->id]]))
        ->assertOk()
        ->streamedContent();

    expect($content)->toContain('Apollo')
        ->and($content)->not->toContain('Borealis')
        ->and($content)->not->toContain('Bella Boss');
});

test('a user of one organization cannot export the hours by project of another', function () {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsHoursByProjectExportUrl($ownerB->currentOrganization))
        ->assertNotFound();
});
