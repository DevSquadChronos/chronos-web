<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;

use function Pest\Laravel\actingAs;

/** @return array{owner: User, organization: Organization, project: Project} */
function overviewExportOrganization(): array
{
    $setup                                                   = reportsOrganization();
    ['organization' => $organization, 'project' => $project] = $setup;

    $amy = reportsMember($organization, 'Amy Dev');
    $zed = reportsMember($organization, 'Zed Dev');

    reportsTrack($organization, $amy, $project, '2026-10-19 00:30:00', 136800);
    reportsTrack($organization, $amy, $project, '2026-10-20 09:00:00', 7200, ['manually_adjusted_at' => now()]);

    $session = reportsSession($organization, $zed, $project);
    reportsTrack($organization, $zed, $project, '2026-10-19 09:00:00', 27000);
    reportsTrack($organization, $zed, $project, '2026-10-20 09:00:00', 7200, ['manually_adjusted_at' => now()]);
    reportsSamples($organization, $session, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, $session, '2026-10-19 10:00:00', mouse: 0, keyboard: 0, count: 30);
    reportsMeetingSamples($organization, $session, '2026-10-19 11:00:00', 30);

    return $setup;
}

test('the activity summary export follows the requested sort and lists every flag', function (): void {
    ['owner' => $owner, 'organization' => $organization] = overviewExportOrganization();

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['period' => 'last-week', 'sort' => 'manual', 'direction' => 'desc'])));

    expect($rows)->toBe([
        ['Person', 'Tracked', 'Idle %', 'Idle', 'Meeting %', 'Meeting', 'Activity %', 'Manual', 'Flags'],
        ['Amy Dev', '40h 00m', '0', '0h 00m', '0', '0h 00m', '', '2h 00m', ''],
        ['Zed Dev', '9h 30m', '5', '0h 30m', '5', '0h 30m', '0', '2h 00m', 'Below expected; Low activity; High manual'],
        ['Olivia Owner', '0h 00m', '0', '0h 00m', '0', '0h 00m', '', '0h 00m', 'Below expected'],
    ]);
});

test('the activity summary export defaults to tracked time, highest first', function (): void {
    ['owner' => $owner, 'organization' => $organization] = overviewExportOrganization();

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['period' => 'last-week'])));

    expect(array_column($rows, 0))->toBe(['Person', 'Amy Dev', 'Zed Dev', 'Olivia Owner']);
});

test('the hours by day export has one column per date and rows by name', function (): void {
    ['owner' => $owner, 'organization' => $organization] = overviewExportOrganization();

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect($rows)->toBe([
        ['Person', '2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22', '2026-10-23', '2026-10-24', '2026-10-25'],
        ['Amy Dev', '38.0', '2.0', '0', '0', '0', '0', '0'],
        ['Olivia Owner', '0', '0', '0', '0', '0', '0', '0'],
        ['Zed Dev', '7.5', '2.0', '0', '0', '0', '0', '0'],
    ]);
});

test('an export with nobody in scope holds only the header row', function (string $export, array $header): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, $export, ['period' => 'yesterday', 'project' => [$project->id]])));

    expect($rows)->toBe([$header]);
})->with([
    'activity summary' => ['activity-summary', ['Person', 'Tracked', 'Idle %', 'Idle', 'Meeting %', 'Meeting', 'Activity %', 'Manual', 'Flags']],
    'hours by day'     => ['hours-by-day', ['Person', '2026-10-28']],
]);

test('names that look like formulas are escaped', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, '=HYPERLINK("x")');

    $summary = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['period' => 'last-week'])));
    $heatmap = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', ['period' => 'last-week'])));

    expect(array_column($summary, 0))->toContain('\'=HYPERLINK("x")')
        ->and(array_column($heatmap, 0))->toContain('\'=HYPERLINK("x")');
});

test('the download is named after the export and the period and is never cached', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $response = actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['period' => 'last-week']));

    $response->assertOk()->assertDownload('chronos-activity-summary-2026-10-19-2026-10-25.csv');

    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a viewer without report access is refused', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $member = reportsMember($organization, 'Mo Member');
    $member->update(['current_organization_id' => $organization->id]);

    actingAs($member)->get(reportsExportUrl($organization, 'activity-summary'))->assertForbidden();
});

test('an invalid sort is a validation error and an unknown export is not found', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['sort' => 'salary']))->assertInvalid(['sort']);
    actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['direction' => 'sideways']))->assertInvalid(['direction']);
    actingAs($owner)->get(reportsExportUrl($organization, 'payroll'))->assertNotFound();
});

test('the export is throttled to ten requests a minute', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $url = reportsExportUrl($organization, 'hours-by-day');

    foreach (range(1, 10) as $_) {
        actingAs($owner)->get($url)->assertOk();
    }

    actingAs($owner)->get($url)->assertTooManyRequests();
});

test('sorting by activity puts people without any last, by name', function (string $direction): void {
    ['owner' => $owner, 'organization' => $organization] = overviewExportOrganization();

    $rows = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'activity-summary', ['period' => 'last-week', 'sort' => 'activity', 'direction' => $direction])));

    expect(array_column($rows, 0))->toBe(['Person', 'Zed Dev', 'Amy Dev', 'Olivia Owner']);
})->with(['asc', 'desc']);
