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

    $rows = reportsCsvRows(actingAs($ownerA)->get(reportsManualTimeExportUrl($organizationA, $export, ['person' => [$devB->id]])));

    expect(implode("\n", array_map(fn(array $row) => implode(',', $row), $rows)))->not->toContain('Bruno Dev')
        ->toContain('Alice Dev');

    actingAs($ownerA)->get(reportsManualTimeExportUrl($organizationB, $export))->assertNotFound();
})->with(['summary', 'log']);

test('the overview never holds another organization\'s people, hours or activity', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    reportsMember($organizationB, 'Bruno Dev');

    $shared = reportsMember($organizationA, 'Sam Shared');
    $organizationB->users()->attach($shared, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    reportsTrack($organizationA, $shared, $projectA, '2026-10-20 09:00:00', 3600);
    reportsSamples($organizationA, reportsSession($organizationA, $shared, $projectA), '2026-10-20 09:30:00', mouse: 90);
    reportsTrack($organizationB, $shared, $projectB, '2026-10-20 12:00:00', 18000, ['manually_adjusted_at' => now()]);
    reportsSamples($organizationB, reportsSession($organizationB, $shared, $projectB), '2026-10-20 12:30:00', mouse: 0, keyboard: 0, count: 30);

    $overview = reportsOverview($ownerA, ['period' => 'last-week']);
    $people   = reportsOverviewPeople($overview);

    expect(array_keys($people))->toEqualCanonicalizing(['Olivia Owner', 'Sam Shared'])
        ->and($people['Sam Shared'])->toMatchArray(['trackedSeconds' => 3600, 'idleSeconds' => 6, 'manualSeconds' => 0, 'activityPercent' => 90])
        ->and(array_column($people['Sam Shared']['days'], 'seconds'))->toBe([0, 3600, 0, 0, 0, 0, 0])
        ->and($overview['totals']['trackedSeconds'])->toBe(3600);
});

test('overview exports never hold another organization\'s people or hours', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    reportsMember($organizationB, 'Bruno Dev');

    $shared = reportsMember($organizationA, 'Sam Shared');
    $organizationB->users()->attach($shared, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    reportsTrack($organizationA, $shared, $projectA, '2026-10-20 09:00:00', 3600);
    reportsTrack($organizationB, $shared, $projectB, '2026-10-20 12:00:00', 18000);

    $summary = reportsCsv(actingAs($ownerA)->get(reportsExportUrl($organizationA, 'activity-summary', ['period' => 'last-week', 'sort' => 'person', 'direction' => 'asc'])));
    $heatmap = reportsCsv(actingAs($ownerA)->get(reportsExportUrl($organizationA, 'hours-by-day', ['period' => 'last-week'])));

    expect(array_column($summary, 0))->toBe(['Person', 'Olivia Owner', 'Sam Shared'])
        ->and($summary[2][1])->toBe('1h 00m')
        ->and(array_column($heatmap, 0))->toBe(['Person', 'Olivia Owner', 'Sam Shared'])
        ->and($heatmap[2][2])->toBe('1.0');
});

test('a user of one organization cannot export the overview of another', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsExportUrl($ownerB->currentOrganization, 'activity-summary'))
        ->assertNotFound();
});

test('hours by project never mixes two organizations', function (): void {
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

test('the hours by project export never contains another organization', function (): void {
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

test('a user of one organization cannot export the hours by project of another', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsHoursByProjectExportUrl($ownerB->currentOrganization))
        ->assertNotFound();
});
