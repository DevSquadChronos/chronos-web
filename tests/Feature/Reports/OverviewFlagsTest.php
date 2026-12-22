<?php

declare(strict_types = 1);

test('high manual needs more than 10% of tracked time added by hand', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $over  = reportsMember($organization, 'Over Dev');
    $exact = reportsMember($organization, 'Exact Dev');

    reportsTrack($organization, $over, $project, '2026-10-19 00:30:00', 128160);
    addedByHand($organization, reportsTrack($organization, $over, $project, '2026-10-20 09:00:00', 15840, ['manually_adjusted_at' => now()]));
    reportsTrack($organization, $exact, $project, '2026-10-19 00:30:00', 129600);
    addedByHand($organization, reportsTrack($organization, $exact, $project, '2026-10-20 09:00:00', 14400, ['manually_adjusted_at' => now()]));

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']));

    expect($people['Over Dev']['flags'])->toBe(['high-manual'])
        ->and($people['Exact Dev']['flags'])->toBe([]);
});

test('flags come in display order and flagged people are counted once', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $mia     = reportsMember($organization, 'Mia Dev');
    $session = reportsSession($organization, $mia, $project);
    $fine    = reportsMember($organization, 'Fine Dev');

    reportsTrack($organization, $mia, $project, '2026-10-19 09:00:00', 28800);
    addedByHand($organization, reportsTrack($organization, $mia, $project, '2026-10-20 09:00:00', 7200, ['manually_adjusted_at' => now()]));
    reportsSamples($organization, $session, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, $session, '2026-10-19 10:00:00', mouse: 40);
    reportsTrack($organization, $fine, $project, '2026-10-19 00:30:00', 144000);

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $people   = reportsOverviewPeople($overview);

    expect($people['Mia Dev']['flags'])->toBe(['below-expected', 'low-activity', 'high-manual'])
        ->and($people['Fine Dev']['flags'])->toBe([])
        ->and($people['Olivia Owner']['flags'])->toBe(['below-expected'])
        ->and($overview['totals']['flaggedCount'])->toBe(2);
});
