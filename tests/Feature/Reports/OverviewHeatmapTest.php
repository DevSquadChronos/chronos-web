<?php

declare(strict_types = 1);

use App\Models\Project;

test('each person-day gets the state of its tracked hours', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $hana = reportsMember($organization, 'Hana Dev');

    $tracked = [
        '2026-10-20' => 14400,
        '2026-10-21' => 21600,
        '2026-10-22' => 28800,
        '2026-10-23' => 32400,
        '2026-10-25' => 10800,
    ];

    foreach ($tracked as $date => $seconds) {
        reportsTrack($organization, $hana, $project, "{$date} 09:00:00", $seconds);
    }

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $people   = reportsOverviewPeople($overview);

    expect($people['Hana Dev']['days'])->toBe([
        ['seconds' => 0, 'ptoSeconds' => 0, 'state' => 'missing'],
        ['seconds' => 14400, 'ptoSeconds' => 0, 'state' => 'short'],
        ['seconds' => 21600, 'ptoSeconds' => 0, 'state' => 'expected'],
        ['seconds' => 28800, 'ptoSeconds' => 0, 'state' => 'expected'],
        ['seconds' => 32400, 'ptoSeconds' => 0, 'state' => 'over'],
        ['seconds' => 0, 'ptoSeconds' => 0, 'state' => 'weekend-off'],
        ['seconds' => 10800, 'ptoSeconds' => 0, 'state' => 'short'],
    ])->and(count($people['Olivia Owner']['days']))->toBe(7);
});

test('this month lists every date ascending and every person has one cell per date', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, 'Hana Dev');

    $overview = reportsOverview($owner, ['period' => 'this-month']);
    $dates    = array_column($overview['days'], 'date');

    expect($dates)->toHaveCount(29)
        ->and($dates[0])->toBe('2026-10-01')
        ->and(array_last($dates))->toBe('2026-10-29')
        ->and($overview['days'][2])->toBe(['date' => '2026-10-03', 'isWeekend' => true])
        ->and(array_map(fn(array $person) => count($person['days']), $overview['people']))->toBe([29, 29]);
});

test('cells under a project filter only count that project', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $zeus = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $hana = reportsMember($organization, 'Hana Dev');

    reportsTrack($organization, $hana, $project, '2026-10-20 09:00:00', 7200);
    reportsTrack($organization, $hana, $zeus, '2026-10-20 12:00:00', 25200);

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'project' => [$project->id]]))['Hana Dev'];

    expect($row['days'][1])->toBe(['seconds' => 7200, 'ptoSeconds' => 0, 'state' => 'short']);
});

test('today under 6h is in progress instead of short or missing', function (int $seconds, string $state): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $hana = reportsMember($organization, 'Hana Dev');

    if ($seconds > 0) {
        reportsTrack($organization, $hana, $project, '2026-10-29 08:00:00', $seconds);
    }

    $days = reportsOverviewPeople(reportsOverview($owner, ['period' => 'this-week']))['Hana Dev']['days'];

    expect(array_last($days))->toBe(['seconds' => $seconds, 'ptoSeconds' => 0, 'state' => $state]);
})->with([
    'nothing yet'        => [0, 'in-progress'],
    'part of the day'    => [10800, 'in-progress'],
    'a full day already' => [25200, 'expected'],
]);
