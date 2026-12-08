<?php

declare(strict_types = 1);

use App\Models\TimeEntry;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('a PTO on Wednesday shows in the heatmap and takes 8h off the expected hours', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']));

    expect($people['Pia Dev']['expectedSeconds'])->toBe(115200)
        ->and($people['Pia Dev']['days'][2])->toBe(['seconds' => 0, 'ptoSeconds' => 28800, 'state' => 'pto'])
        ->and($people['Olivia Owner']['expectedSeconds'])->toBe(144000);
});

test('a PTO lowers expected hours and counts as tracked time, but never as manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');

    foreach (['19', '20', '22', '23'] as $day) {
        reportsTrack($organization, $pia, $project, "2026-10-{$day} 09:00:00", 28800);
    }

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $row      = reportsOverviewPeople($overview)['Pia Dev'];

    expect($row['trackedSeconds'])->toBe(144000)
        ->and($row['manualSeconds'])->toBe(0)
        ->and($row['manualPercent'])->toBe(0)
        ->and($row['expectedSeconds'])->toBe(115200)
        ->and($row['flags'])->toBe([])
        ->and($overview['totals']['trackedSeconds'])->toBe(144000)
        ->and($overview['totals']['manualSeconds'])->toBe(0);
});

test('a PTO on a weekend reads PTO but keeps the expected hours', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-24 09:00:00');

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Pia Dev'];

    expect($row['expectedSeconds'])->toBe(144000)
        ->and($row['days'][5])->toBe(['seconds' => 0, 'ptoSeconds' => 28800, 'state' => 'pto']);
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

test('time tracked on a PTO day still reads PTO and adds to the PTO in tracked', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-21 18:00:00', 7200);

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Pia Dev'];

    expect($row['days'][2])->toBe(['seconds' => 7200, 'ptoSeconds' => 28800, 'state' => 'pto'])
        ->and($row['trackedSeconds'])->toBe(36000)
        ->and($row['expectedSeconds'])->toBe(115200);
});

test('a project filter keeps PTO days in the heatmap and the expected hours', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-20 09:00:00', 3600);

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'project' => [$project->id]]))['Pia Dev'];

    expect($row['days'][2])->toBe(['seconds' => 0, 'ptoSeconds' => 28800, 'state' => 'pto'])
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

test('the hours by day export keeps the worked hours on a PTO day', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-21 09:00:00', 28800);

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect(collect($rows)->firstWhere(0, 'Pia Dev'))->toBe(['Pia Dev', '0', '0', 'PTO (8h) + 8.0', '0', '0', '0', '0']);
});

test('the hours by day export shows a partial worked total next to the PTO', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-21 18:00:00', 5400);

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect(collect($rows)->firstWhere(0, 'Pia Dev')[3])->toBe('PTO (8h) + 1.5');
});

test('the hours by day export adds up to the Tracked total of the activity summary', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsTrack($organization, $pia, $project, '2026-10-19 09:00:00', 28800);
    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-21 09:00:00', 28800);

    $query         = ['period' => 'last-week'];
    $hoursByDayRow = collect(reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', $query))))->firstWhere(0, 'Pia Dev');
    $summaryRow    = collect(reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', $query))))->firstWhere(0, 'Pia Dev');

    $workedHoursInGrid = collect(array_slice($hoursByDayRow, 1))
        ->sum(fn(string $cell): float => str_starts_with($cell, 'PTO (8h)') ? 8.0 + (float) str_replace(['PTO (8h) + ', 'PTO (8h)'], ['', '0'], $cell) : (float) $cell);

    expect($workedHoursInGrid)->toEqual(24.0)
        ->and($summaryRow[1])->toBe('24h 00m');
});

test('the hours by day export keeps the filtered worked hours on a PTO day', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    reportsPto($organization, $pia, '2026-10-21 09:00:00');
    reportsTrack($organization, $pia, $project, '2026-10-21 18:00:00', 3600);

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week', 'project' => [$project->id]])));

    expect(collect($rows)->firstWhere(0, 'Pia Dev')[3])->toBe('PTO (8h) + 1.0');
});

test('the hours by day export leaves worked-only and PTO-only days as they were', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $workedMember  = reportsMember($organization, 'Wes Worked');
    $ptoOnlyMember = reportsMember($organization, 'Pia Dev');

    reportsTrack($organization, $workedMember, $project, '2026-10-21 09:00:00', 27000);
    reportsPto($organization, $ptoOnlyMember, '2026-10-21 09:00:00');

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect(collect($rows)->firstWhere(0, 'Wes Worked')[3])->toBe('7.5')
        ->and(collect($rows)->firstWhere(0, 'Pia Dev')[3])->toBe('PTO (8h)');
});

test('a PTO that crosses midnight splits its paid hours across both days in the heatmap and the export', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $pia = reportsMember($organization, 'Pia Dev');

    $organization->run(fn() => TimeEntry::factory()->pto()->create([
        'user_id'    => $pia->id,
        'started_at' => CarbonImmutable::parse('2026-10-20 18:00:00', 'UTC'),
        'ended_at'   => CarbonImmutable::parse('2026-10-21 02:00:00', 'UTC'),
    ]));

    $row  = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Pia Dev'];
    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect($row['days'][1])->toBe(['seconds' => 0, 'ptoSeconds' => 21600, 'state' => 'pto'])
        ->and($row['days'][2])->toBe(['seconds' => 0, 'ptoSeconds' => 7200, 'state' => 'pto'])
        ->and($row['expectedSeconds'])->toBe(144000 - 21600 - 7200)
        ->and(collect($rows)->firstWhere(0, 'Pia Dev'))->toBe(['Pia Dev', '0', 'PTO (6h)', 'PTO (2h)', '0', '0', '0', '0']);
});
