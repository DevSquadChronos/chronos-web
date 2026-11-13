<?php

declare(strict_types = 1);

use function Pest\Laravel\actingAs;

test('a PTO on Wednesday shows in the heatmap and takes 8h off the expected hours', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']));

    expect($people['Pia Dev']['expectedSeconds'])->toBe(115200)
        ->and($people['Pia Dev']['days'][2])->toBe(['seconds' => 0, 'state' => 'pto'])
        ->and($people['Olivia Owner']['expectedSeconds'])->toBe(144000);
});

test('a PTO only lowers expected hours and never counts as tracked or manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');

    foreach (['19', '20', '22', '23'] as $day) {
        reportsTrack($organization, $pia, $project, "2026-10-{$day} 09:00:00", 28800);
    }

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $row      = reportsOverviewPeople($overview)['Pia Dev'];

    expect($row['trackedSeconds'])->toBe(115200)
        ->and($row['manualSeconds'])->toBe(0)
        ->and($row['expectedSeconds'])->toBe(115200)
        ->and($row['flags'])->toBe([])
        ->and($overview['totals']['trackedSeconds'])->toBe(115200)
        ->and($overview['totals']['manualSeconds'])->toBe(0);
});

test('a PTO on a weekend reads PTO but keeps the expected hours', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-24 09:00:00');

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Pia Dev'];

    expect($row['expectedSeconds'])->toBe(144000)
        ->and($row['days'][5])->toBe(['seconds' => 0, 'state' => 'pto']);
});

test('PTO on every workday expects nothing and raises no expected-hours flag', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    foreach (['19', '20', '21', '22', '23'] as $day) {
        reportsPto($organization, $pia, "2026-10-{$day} 09:00:00");
    }

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Pia Dev'];

    expect($row['expectedSeconds'])->toBe(0)
        ->and($row['flags'])->toBe([]);
});

test('time tracked on a PTO day still reads PTO and counts toward tracked', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-21 18:00:00', 7200);

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Pia Dev'];

    expect($row['days'][2])->toBe(['seconds' => 7200, 'state' => 'pto'])
        ->and($row['trackedSeconds'])->toBe(7200)
        ->and($row['expectedSeconds'])->toBe(115200);
});

test('a project filter keeps PTO days in the heatmap and the expected hours', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-20 09:00:00', 3600);

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'project' => [$project->id]]))['Pia Dev'];

    expect($row['days'][2])->toBe(['seconds' => 0, 'state' => 'pto'])
        ->and($row['expectedSeconds'])->toBe(115200)
        ->and($row['trackedSeconds'])->toBe(3600);
});

test('the hours by day export writes PTO (8h) on a PTO day', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect(collect($rows)->firstWhere(0, 'Pia Dev'))->toBe(['Pia Dev', '0', '0', 'PTO (8h)', '0', '0', '0', '0']);
});
