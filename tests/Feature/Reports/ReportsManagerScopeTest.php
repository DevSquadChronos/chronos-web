<?php

declare(strict_types = 1);

use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

/** @return array{manager: App\Models\User, organization: App\Models\Organization, shared: Project, other: Project} */
function reportsManagerOrganization(): array
{
    ['owner' => $owner, 'organization' => $organization, 'project' => $shared] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);

    $other = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));

    $alice = reportsMember($organization, 'Alice Peer');
    $bob   = reportsMember($organization, 'Bob Stranger');

    attachToProject($organization, $shared, $manager);
    attachToProject($organization, $shared, $alice);
    attachToProject($organization, $other, $bob);

    return ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other];
}

test('a product manager sees only project peers and themself in the people and team counts', function (): void {
    ['manager' => $manager] = reportsManagerOrganization();

    $props = reportsProps($manager);
    $teams = collect($props['teamOptions'])->keyBy('value');

    expect($props['scope']->value)->toBe('projects')
        ->and(reportsOfferedPeople($props))->toEqualCanonicalizing(['Pat Manager', 'Alice Peer'])
        ->and($teams[DefaultOrganizationRoles::OWNER]['count'])->toBe(0)
        ->and($teams[DefaultOrganizationRoles::MANAGER]['count'])->toBe(1)
        ->and($teams[DefaultOrganizationRoles::MEMBER]['count'])->toBe(1)
        ->and(array_column($props['projectOptions'], 'label'))->toBe(['Apollo']);
});

test('a product manager cannot widen the scope with a person or project id', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'other' => $other] = reportsManagerOrganization();

    $bob = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    $props = reportsProps($manager, ['person' => [$bob->id], 'project' => [$other->id]]);

    expect($props['filters']['people'])->toBe([])
        ->and($props['filters']['projects'])->toBe([])
        ->and(reportsOfferedPeople($props))->toEqualCanonicalizing(['Pat Manager', 'Alice Peer']);
});

test('the project filter for a product manager never lists someone outside their reach', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared] = reportsManagerOrganization();

    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();
    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();

    reportsTrack($organization, $bob, $shared);
    reportsTrack($organization, $alice, $shared);

    $props = reportsProps($manager, ['project' => [$shared->id]]);

    expect(reportsOfferedPeople($props))->toBe(['Alice Peer']);
});

test('hours by project counts only the time of people and projects a product manager can see', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    reportsTrack($organization, $manager, $shared, seconds: 3600);
    reportsTrack($organization, $alice, $shared, '2026-10-22 10:00:00', 3600);
    reportsTrack($organization, $alice, $other, '2026-10-22 12:00:00', 7200);
    reportsTrack($organization, $bob, $shared, '2026-10-23 10:00:00', 7200);
    reportsTrack($organization, $bob, $other, '2026-10-23 12:00:00', 7200);

    $section = reportsHoursByProject($manager);

    expect(array_column($section['projects'], 'name'))->toBe(['Apollo'])
        ->and($section['totalSeconds'])->toBe(7200)
        ->and($section['projects'][0]['share'])->toBe(100)
        ->and(array_column($section['projects'][0]['people'], 'name'))->toEqualCanonicalizing(['Pat Manager', 'Alice Peer'])
        ->and($section['peopleCount'])->toBe(2);
});

test('hours by project counts only the time of people and projects a product manager can see', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    reportsTrack($organization, $manager, $shared, seconds: 3600);
    reportsTrack($organization, $alice, $shared, '2026-10-22 10:00:00', 3600);
    reportsTrack($organization, $alice, $other, '2026-10-22 12:00:00', 7200);
    reportsTrack($organization, $bob, $shared, '2026-10-23 10:00:00', 7200);
    reportsTrack($organization, $bob, $other, '2026-10-23 12:00:00', 7200);

    $section = reportsHoursByProject($manager);

    expect(array_column($section['projects'], 'name'))->toBe(['Apollo'])
        ->and($section['totalSeconds'])->toBe(7200)
        ->and($section['projects'][0]['share'])->toBe(100)
        ->and(array_column($section['projects'][0]['people'], 'name'))->toEqualCanonicalizing(['Pat Manager', 'Alice Peer'])
        ->and($section['peopleCount'])->toBe(2);
});

test('a product manager without peers sees only themself', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $manager = reportsMember($organization, 'Lonely Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);

    $props = reportsProps($manager);

    expect(reportsOfferedPeople($props))->toBe(['Lonely Manager'])
        ->and($props['hasPeople'])->toBeTrue();
});

test('admins and owners see everyone including the owner', function (string $role): void {
    ['organization' => $organization] = reportsOrganization();

    $viewer = reportsMember($organization, 'Ada Admin', $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    reportsMember($organization, 'Dev One');

    $props = reportsProps($viewer);

    expect(reportsOfferedPeople($props))->toEqualCanonicalizing(['Olivia Owner', 'Ada Admin', 'Dev One']);
})->with([
    DefaultOrganizationRoles::ADMIN,
]);

test('a role with nobody in the visible set is still listed with a zero count', function (): void {
    ['manager' => $manager] = reportsManagerOrganization();

    $teams = collect(reportsProps($manager)['teamOptions'])->keyBy('value');

    expect($teams->has(DefaultOrganizationRoles::ADMIN))->toBeTrue()
        ->and($teams[DefaultOrganizationRoles::ADMIN]['count'])->toBe(0);
});

test('hours by project lists only people a product manager can see in the person grouping', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    reportsTrack($organization, $alice, $shared, seconds: 3600);
    reportsTrack($organization, $alice, $other, '2026-10-22 12:00:00', 7200);
    reportsTrack($organization, $bob, $shared, '2026-10-23 10:00:00', 7200);

    $people = reportsHoursByProject($manager)['people'];

    expect(array_column($people, 'name'))->toBe(['Alice Peer'])
        ->and($people[0]['seconds'])->toBe(3600)
        ->and(array_column($people[0]['projects'], 'name'))->toBe(['Apollo']);
});

test('hours by project lists only people a product manager can see in the person grouping', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    reportsTrack($organization, $alice, $shared, seconds: 3600);
    reportsTrack($organization, $alice, $other, '2026-10-22 12:00:00', 7200);
    reportsTrack($organization, $bob, $shared, '2026-10-23 10:00:00', 7200);

    $people = reportsHoursByProject($manager)['people'];

    expect(array_column($people, 'name'))->toBe(['Alice Peer'])
        ->and($people[0]['seconds'])->toBe(3600)
        ->and(array_column($people[0]['projects'], 'name'))->toBe(['Apollo']);
});

test('a product manager\'s overview never counts time on projects they do not manage', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();

    foreach (['19', '20', '21', '22', '23'] as $day) {
        reportsTrack($organization, $alice, $shared, "2026-10-{$day} 09:00:00", 28800);
    }

    reportsTrack($organization, $alice, $other, '2026-10-24 09:00:00', 36000, ['manually_adjusted_at' => now()]);
    reportsSamples($organization, reportsSession($organization, $alice, $shared), '2026-10-19 10:00:00', mouse: 80);
    reportsSamples($organization, reportsSession($organization, $alice, $other), '2026-10-24 10:00:00', mouse: 0, keyboard: 0, count: 60);

    $row = reportsOverviewPeople(reportsOverview($manager, ['period' => 'last-week']))['Alice Peer'];

    expect($row)->toMatchArray([
        'trackedSeconds'  => 144000,
        'idleSeconds'     => 12,
        'manualSeconds'   => 0,
        'activityPercent' => 80,
        'flags'           => [],
    ])->and(array_column($row['days'], 'seconds'))->toBe([28800, 28800, 28800, 28800, 28800, 0, 0]);
});

test('a product manager\'s exports leave out unmanaged projects and the flags they would raise', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();

    foreach (['19', '20', '21', '22', '23'] as $day) {
        reportsTrack($organization, $alice, $shared, "2026-10-{$day} 09:00:00", 28800);
    }

    reportsTrack($organization, $alice, $other, '2026-10-24 09:00:00', 36000, ['manually_adjusted_at' => now()]);

    $summary = collect(reportsCsv(actingAs($manager)->get(reportsExportUrl($organization, 'activity-summary', ['period' => 'last-week']))))->keyBy(0);
    $heatmap = collect(reportsCsv(actingAs($manager)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week']))))->keyBy(0);

    expect($summary->keys()->all())->toEqualCanonicalizing(['Person', 'Pat Manager', 'Alice Peer'])
        ->and($summary['Alice Peer'])->toBe(['Alice Peer', '40h 00m', '0', '0h 00m', '', '0h 00m', ''])
        ->and($heatmap['Alice Peer'])->toBe(['Alice Peer', '8.0', '8.0', '8.0', '8.0', '8.0', '0', '0']);
});
