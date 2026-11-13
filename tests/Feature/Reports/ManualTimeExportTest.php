<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Project;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('the manual hours export matches the table and ends with a totals row', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');

    manualTimeEntry($organization, $alice, $project, 35 * 3600);
    manualTimeAdded($organization, $alice, $project, 5 * 3600, '2026-10-22 09:00:00');
    manualTimeEntry($organization, $bruno, $project, 8 * 3600);

    $response = actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'summary'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload('chronos-manual-time-2026-10-19-2026-10-25.csv');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and(reportsCsvRows($response))->toBe([
            ['Person', 'Manual time', 'Tracked time', 'Manual share', 'Edits', 'High manual'],
            ['Alice Dev', '5h 0m', '40h 0m', '12.5%', '1', 'Yes'],
            ['Total', '5h 0m', '40h 0m', '12.5%', '1', 'Yes'],
        ]);
});

test('the manual hours export follows the filters', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeAdded($organization, $alice, $project, 3600);
    manualTimeAdded($organization, reportsMember($organization, 'Bruno Dev'), $project, 3600);

    $rows = reportsCsvRows(actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'summary', ['person' => [$alice->id]])));

    expect(array_column($rows, 0))->toBe(['Person', 'Alice Dev', 'Total']);
});

test('both exports follow a custom range', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeEntry($organization, $alice, $project, 3600, '2026-10-21 09:00:00');
    manualTimeAdded($organization, $alice, $project, 1800, '2026-10-07 09:00:00');

    $range = ['period' => 'range', 'start' => '2026-10-05', 'end' => '2026-10-11'];

    $summary = actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'summary', $range))
        ->assertOk()
        ->assertDownload('chronos-manual-time-2026-10-05-2026-10-11.csv');

    $log = actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'log', $range))
        ->assertOk()
        ->assertDownload('chronos-edit-log-2026-10-05-2026-10-11.csv');

    expect(reportsCsvRows($summary)[1])->toBe(['Alice Dev', '0h 30m', '0h 30m', '100.0%', '1', 'Yes'])
        ->and(array_column(reportsCsvRows($log), 0))->toBe(['Day', '2026-10-07']);
});

test('the edit log export lists every matching change, newest first, ignoring the page', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $entry = manualTimeEntry($organization, $alice, $project, 5400, '2026-10-21 09:00:00');

    foreach (range(1, 29) as $minute) {
        manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, at: sprintf('2026-10-22 09:%02d:00', $minute));
    }

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:00:00', $project->id),
        'after'  => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:30:00', $project->id),
    ], '2026-10-23 08:15:00', $owner, 'Client call ran long');

    $response = actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'log', ['log_page' => 2]))
        ->assertOk()
        ->assertDownload('chronos-edit-log-2026-10-19-2026-10-25.csv');

    $rows = reportsCsvRows($response);

    expect($rows)->toHaveCount(31)
        ->and($rows[0])->toBe(['Day', 'Person', 'Changed at', 'Change', 'Before', 'After', 'Difference', 'Changed by', 'Reason'])
        ->and($rows[1])->toBe(['2026-10-21', 'Alice Dev', '2026-10-23 08:15', 'Edited', '09:00 – 10:00', '09:00 – 10:30', '+0h 30m', 'Olivia Owner', 'Client call ran long']);
});

test('added and deleted changes leave the missing side empty', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $removed = manualTimeEntry($organization, $alice, $project, 2700, '2026-10-21 11:00:00');

    manualTimeAdded($organization, $alice, $project, 3600, '2026-10-21 14:00:00');
    $organization->run(fn() => $removed->delete());
    manualTimeAdjustment($organization, $removed, TimeEntryAdjustmentAction::Deleted, [
        'before' => manualTimeSnapshot('2026-10-21 11:00:00', '2026-10-21 11:45:00', $project->id),
        'after'  => [],
    ], '2026-10-23 10:00:00');

    $rows = reportsCsvRows(actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'log')));

    expect(array_map(fn(array $row) => array_slice($row, 3, 4), array_slice($rows, 1)))->toBe([
        ['Deleted', '11:00 – 11:45', '', '-0h 45m'],
        ['Added', '', '14:00 – 15:00', '+1h 0m'],
    ]);
});

test('text that a spreadsheet would run as a formula is escaped', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, '=Alice Dev');
    $entry = manualTimeEntry($organization, $alice, $project, 3600);

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Created, reason: '=HYPERLINK("http://evil.test")');

    $log     = reportsCsvRows(actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'log')));
    $summary = reportsCsvRows(actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'summary')));

    expect($log[1][1])->toBe("'=Alice Dev")
        ->and($log[1][8])->toBe("'=HYPERLINK(\"http://evil.test\")")
        ->and($summary[1][0])->toBe("'=Alice Dev");
});

test('a product manager exports only the people in their scope', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $shared] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    $other = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));
    $alice = reportsMember($organization, 'Alice Peer');
    $bob   = reportsMember($organization, 'Bob Stranger');

    attachToProject($organization, $shared, $manager);
    attachToProject($organization, $shared, $alice);
    attachToProject($organization, $other, $bob);

    manualTimeAdded($organization, $alice, $shared, 3600);
    manualTimeAdded($organization, $bob, $other, 3600);

    $summary = reportsCsvRows(actingAs($manager)->get(reportsManualTimeExportUrl($organization, 'summary', ['person' => [$bob->id]])));
    $log     = reportsCsvRows(actingAs($manager)->get(reportsManualTimeExportUrl($organization, 'log')));

    expect(array_column($summary, 0))->toBe(['Person', 'Alice Peer', 'Total'])
        ->and(array_column($log, 1))->toBe(['Person', 'Alice Peer']);
});

test('a developer cannot export', function (string $export): void {
    ['organization' => $organization] = reportsOrganization();

    actingAs(activeMemberOf($organization))
        ->get(reportsManualTimeExportUrl($organization, $export))
        ->assertForbidden();
})->with(['summary', 'log']);

test('the exports are throttled to ten requests a minute', function (string $export): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $url = reportsManualTimeExportUrl($organization, $export);

    foreach (range(1, 10) as $_) {
        actingAs($owner)->get($url)->assertOk();
    }

    actingAs($owner)->get($url)->assertTooManyRequests();
})->with(['summary', 'log']);

test('an export with nothing to show still has its header', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    expect(reportsCsvRows(actingAs($owner)->get(reportsManualTimeExportUrl($organization, 'log'))))
        ->toBe([['Day', 'Person', 'Changed at', 'Change', 'Before', 'After', 'Difference', 'Changed by', 'Reason']]);
});
