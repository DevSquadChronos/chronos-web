<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Support\DefaultOrganizationRoles;

test('a project filter narrows the numbers while flags keep every visible project', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $zeus  = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $alice = reportsMember($organization, 'Alice Dev');

    foreach (['19', '20', '21', '22', '23'] as $day) {
        reportsTrack($organization, $alice, $apollo, "2026-10-{$day} 09:00:00", 28800);
        addedByHand($organization, reportsTrack($organization, $alice, $zeus, "2026-10-{$day} 18:00:00", 3600, ['manually_adjusted_at' => now()]));
    }

    $apolloSession = reportsSession($organization, $alice, $apollo);
    reportsSamples($organization, $apolloSession, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, $apolloSession, '2026-10-19 10:00:00', mouse: 70);
    reportsSamples($organization, reportsSession($organization, $alice, $zeus), '2026-10-20 18:30:00', mouse: 40);

    $filtered = reportsOverview($owner, ['period' => 'last-week', 'project' => [$apollo->id]]);
    $row      = reportsOverviewPeople($filtered)['Alice Dev'];

    expect(array_keys(reportsOverviewPeople($filtered)))->toBe(['Alice Dev'])
        ->and($row)->toMatchArray([
            'trackedSeconds'  => 144000,
            'manualSeconds'   => 0,
            'activityPercent' => 70,
            'flags'           => ['above-expected', 'low-activity', 'high-manual'],
        ])
        ->and(array_column($row['days'], 'seconds'))->toBe([28800, 28800, 28800, 28800, 28800, 0, 0])
        ->and($filtered['totals']['aboveCount'])->toBe(1)
        ->and(reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Alice Dev'])->toMatchArray([
            'trackedSeconds' => 162000,
            'manualSeconds'  => 18000,
            'flags'          => ['above-expected', 'low-activity', 'high-manual'],
        ]);
});

test('a product manager\'s flags never count hours on projects they do not manage, even under a project filter', function (): void {
    ['organization' => $organization, 'project' => $shared] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    $alice  = reportsMember($organization, 'Alice Peer');
    $hidden = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));

    attachToProject($organization, $shared, $manager);
    attachToProject($organization, $shared, $alice);

    reportsTrack($organization, $alice, $shared, '2026-10-19 00:30:00', 144000);
    addedByHand($organization, reportsTrack($organization, $alice, $hidden, '2026-10-24 09:00:00', 36000, ['manually_adjusted_at' => now()]));

    expect(reportsOverviewPeople(reportsOverview($manager, ['period' => 'last-week', 'project' => [$shared->id]]))['Alice Peer']['flags'])->toBe([]);
});

test('without a project filter one measurement feeds the numbers and the flags', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    reportsTrack($organization, reportsMember($organization, 'Alice Dev'), $apollo, '2026-10-20 09:00:00', 3600);

    $unfiltered = capturedQueries(fn() => reportsOverview($owner, ['period' => 'last-week']));
    $filtered   = capturedQueries(fn() => reportsOverview($owner, ['period' => 'last-week', 'project' => [$apollo->id]]));

    expect(queriesTouching($filtered, 'from `activities`') - queriesTouching($unfiltered, 'from `activities`'))->toBe(0);
});
