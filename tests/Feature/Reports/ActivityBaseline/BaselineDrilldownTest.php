<?php

declare(strict_types = 1);

use Tests\Support\ActivityBaselineReport;

test('each row carries its tracked days and its flagged periods ordered by date and start', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $mia                                                 = reportsMember($organization, 'Mia Lee');
    $session                                             = baselineSession($organization, $mia);

    trackBaseline($session, '2026-10-19', 73);

    trackActivity($session, '2026-10-21 09:00', 60, 72);
    trackActivity($session, '2026-10-21 10:00', 20, 30);
    trackActivity($session, '2026-10-19 13:00', 30, 95);
    trackActivity($session, '2026-10-19 09:00', 30, 20);
    trackActivity($session, '2026-10-19 10:00', 60, 72);

    $row = ActivityBaselineReport::rowOf(
        ActivityBaselineReport::rows($owner, ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-21']),
        $mia,
    );

    expect(ActivityBaselineReport::periods($row))->toBe([
        ['date' => '2026-10-19', 'start' => '09:00', 'end' => '09:30', 'activity' => 20],
        ['date' => '2026-10-19', 'start' => '13:00', 'end' => '13:30', 'activity' => 95],
        ['date' => '2026-10-21', 'start' => '10:00', 'end' => '10:20', 'activity' => 30],
    ])
        ->and(array_column($row['flaggedPeriods'], 'direction'))->toBe(['below', 'above', 'below'])
        ->and(array_column($row['days'], 'date'))->toBe(['2026-10-19', '2026-10-21'])
        ->and(array_column($row['days'], 'flagged'))->toBe([true, true]);
});

test('a tracked day with every block inside the normal range is not flagged', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $mia                                                 = reportsMember($organization, 'Mia Lee');
    $session                                             = baselineSession($organization, $mia);

    trackBaseline($session, '2026-10-19', 73);
    trackActivity($session, '2026-10-19 09:00', 60, 72);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia);

    expect($row['flaggedPeriods'])->toBe([])
        ->and($row['days'])->toBe([['date' => '2026-10-19', 'activity' => 72, 'flagged' => false]]);
});
