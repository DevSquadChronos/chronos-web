<?php

declare(strict_types = 1);

use Carbon\CarbonImmutable;

test('only past workdays count, so hours tracked today never move the flags', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $this->travelTo(CarbonImmutable::parse('2026-10-28 15:00:00', 'UTC'));

    $dev = reportsMember($organization, 'Steady Dev');
    reportsTrack($organization, $dev, $project, '2026-10-26 09:00:00', 28800);
    reportsTrack($organization, $dev, $project, '2026-10-27 09:00:00', 28800);
    reportsTrack($organization, $dev, $project, '2026-10-28 08:00:00', 21600);

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'this-week']));

    expect($people['Steady Dev']['expectedSeconds'])->toBe(57600)
        ->and($people['Steady Dev']['trackedSeconds'])->toBe(79200)
        ->and($people['Steady Dev']['flags'])->toBe([])
        ->and($people['Olivia Owner']['flags'])->toBe(['below-expected']);
});

test('nobody is below expected on monday morning', function (): void {
    ['owner' => $owner] = reportsOrganization();

    $this->travelTo(CarbonImmutable::parse('2026-10-26 09:00:00', 'UTC'));

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'this-week']))['Olivia Owner'];

    expect($row['expectedSeconds'])->toBe(0)
        ->and($row['flags'])->toBe([]);
});

test('a period without workdays expects nothing and flags nobody', function (): void {
    ['owner' => $owner] = reportsOrganization();

    $this->travelTo(CarbonImmutable::parse('2026-10-26 15:00:00', 'UTC'));

    $overview = reportsOverview($owner, ['period' => 'yesterday']);
    $row      = reportsOverviewPeople($overview)['Olivia Owner'];

    expect($row['expectedSeconds'])->toBe(0)
        ->and($row['flags'])->toBe([])
        ->and($overview['totals']['belowCount'])->toBe(0)
        ->and($overview['totals']['aboveCount'])->toBe(0);
});

test('below and above expected follow the 92% and 108% thresholds', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $tracked = [
        'Under Dev'   => 108000,
        'Floor Dev'   => 132480,
        'Over Dev'    => 158400,
        'Ceiling Dev' => 155520,
    ];

    foreach ($tracked as $name => $seconds) {
        reportsTrack($organization, reportsMember($organization, $name), $project, '2026-10-19 00:30:00', $seconds);
    }

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $people   = reportsOverviewPeople($overview);

    expect($people['Under Dev']['expectedSeconds'])->toBe(144000)
        ->and($people['Under Dev']['flags'])->toBe(['below-expected'])
        ->and($people['Floor Dev']['flags'])->toBe([])
        ->and($people['Over Dev']['flags'])->toBe(['above-expected'])
        ->and($people['Ceiling Dev']['flags'])->toBe([])
        ->and($people['Olivia Owner']['flags'])->toBe(['below-expected'])
        ->and($overview['totals']['belowCount'])->toBe(2)
        ->and($overview['totals']['aboveCount'])->toBe(1);
});
