<?php

declare(strict_types = 1);

use App\Actions\Reports\ResolveProjectPendingSync;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

const HOURS_BY_PROJECT_EXPORT_HEADER = ['Project', 'Person', 'Tracked', 'Sync pending'];

/** @return array<int, array<int, string|null>> */
function hoursByProjectCsv(TestResponse $response): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $response->streamedContent());
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($stream);

    return $rows;
}

function hoursByProjectExportProject(Organization $organization, string $name): Project
{
    return $organization->run(fn() => Project::factory()->create(['name' => $name]));
}

test('the export has one line per project and person with their tracked time', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectExportProject($organization, 'Borealis');
    $dev      = reportsMember($organization, 'Dev One');

    reportsTrack($organization, $owner, $apollo, seconds: 3600);
    reportsTrack($organization, $dev, $apollo, '2026-10-22 10:00:00', 7200);
    reportsTrack($organization, $dev, $borealis, '2026-10-23 10:00:00', 5400);

    $rows = hoursByProjectCsv(actingAs($owner)->get(reportsHoursByProjectExportUrl($organization)));

    expect($rows[0])->toBe(HOURS_BY_PROJECT_EXPORT_HEADER)
        ->and(array_map(fn(array $row) => array_slice($row, 0, 3), array_slice($rows, 1)))->toBe([
            ['Apollo', 'Dev One', '2:00:00'],
            ['Apollo', 'Olivia Owner', '1:00:00'],
            ['Borealis', 'Dev One', '1:30:00'],
        ]);
});

test('a pto day is left out of the export', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    reportsTrack($organization, $owner, $apollo, seconds: 3600);
    reportsPto($organization, $owner, '2026-10-22 12:00:00');

    $response = actingAs($owner)->get(reportsHoursByProjectExportUrl($organization, ['group' => 'person']));

    $response->assertOk();
    expect(array_map(fn(array $row) => array_slice($row, 0, 3), array_slice(hoursByProjectCsv($response), 1)))->toBe([
        ['Apollo', 'Olivia Owner', '1:00:00'],
    ]);
});

test('the sync pending column repeats the pending time of the project', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $dev = reportsMember($organization, 'Dev One');

    reportsTrack($organization, $owner, $apollo, seconds: 3600);
    reportsTrack($organization, $dev, $apollo, '2026-10-22 10:00:00', 7200);

    $this->mock(ResolveProjectPendingSync::class)->shouldReceive('handle')->andReturn(5400);

    $rows = hoursByProjectCsv(actingAs($owner)->get(reportsHoursByProjectExportUrl($organization)));

    expect(array_column(array_slice($rows, 1), 3))->toBe(['1:30:00', '1:30:00']);
});

test('grouped by person the file lists each person with their projects first', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectExportProject($organization, 'Borealis');
    $dev      = reportsMember($organization, 'Dev One');

    reportsTrack($organization, $owner, $apollo, seconds: 1800);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', 5400);
    reportsTrack($organization, $dev, $apollo, '2026-10-23 10:00:00', 3600);

    $rows = hoursByProjectCsv(actingAs($owner)->get(reportsHoursByProjectExportUrl($organization, ['group' => 'person'])));

    expect(array_map(fn(array $row) => "{$row[1]} / {$row[0]}", array_slice($rows, 1)))
        ->toBe(['Olivia Owner / Borealis', 'Olivia Owner / Apollo', 'Dev One / Apollo']);
});

test('an invalid grouping is refused', function () {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    actingAs($owner)
        ->get(reportsHoursByProjectExportUrl($organization, ['group' => 'team']))
        ->assertSessionHasErrors('group');
});

test('the period and filters apply to the export', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectExportProject($organization, 'Borealis');
    $dev      = reportsMember($organization, 'Dev One');

    reportsTrack($organization, $owner, $apollo, seconds: 3600);
    reportsTrack($organization, $dev, $borealis, '2026-10-22 10:00:00', 3600);
    reportsTrack($organization, $dev, $apollo, '2026-10-05 10:00:00', 3600);

    $lines = fn(array $query) => array_map(
        fn(array $row) => "{$row[0]} / {$row[1]}",
        array_slice(hoursByProjectCsv(actingAs($owner)->get(reportsHoursByProjectExportUrl($organization, $query))), 1),
    );

    expect($lines(['person' => [$dev->id]]))->toBe(['Borealis / Dev One'])
        ->and($lines(['project' => [$apollo->id]]))->toBe(['Apollo / Olivia Owner'])
        ->and($lines(['team' => [DefaultOrganizationRoles::OWNER]]))->toBe(['Apollo / Olivia Owner'])
        ->and($lines([]))->toBe(['Apollo / Olivia Owner', 'Borealis / Dev One'])
        ->and($lines(['period' => 'this-month']))->toBe(['Apollo / Dev One', 'Apollo / Olivia Owner', 'Borealis / Dev One']);
});

test('a product manager only exports the people they manage', function () {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    reportsTrack($organization, $alice, $shared, seconds: 3600);
    reportsTrack($organization, $alice, $other, '2026-10-22 12:00:00', 3600);
    reportsTrack($organization, $bob, $shared, '2026-10-23 10:00:00', 3600);

    $rows = hoursByProjectCsv(actingAs($manager)->get(reportsHoursByProjectExportUrl($organization)));

    expect(array_map(fn(array $row) => array_slice($row, 0, 2), array_slice($rows, 1)))->toBe([['Apollo', 'Alice Peer']]);
});

test('names that look like formulas are escaped', function () {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $evil = hoursByProjectExportProject($organization, '=HYPERLINK("http://evil")');
    $owner->update(['name' => '@Olivia']);

    reportsTrack($organization, $owner, $evil);

    $row = hoursByProjectCsv(actingAs($owner)->get(reportsHoursByProjectExportUrl($organization)))[1];

    expect($row[0])->toBe("'=HYPERLINK(\"http://evil\")")
        ->and($row[1])->toBe("'@Olivia");
});

test('the export is only the header when no one matches', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    reportsTrack($organization, $owner, $project);

    $response = actingAs($owner)->get(reportsHoursByProjectExportUrl($organization, ['team' => [DefaultOrganizationRoles::ADMIN]]));

    expect(hoursByProjectCsv($response))->toBe([HOURS_BY_PROJECT_EXPORT_HEADER]);
});

test('the file is a csv download named after the period', function () {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    actingAs($owner)
        ->get(reportsHoursByProjectExportUrl($organization))
        ->assertOk()
        ->assertDownload('chronos-hours-by-project-2026-10-19-2026-10-25.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});

test('a developer and a guest are refused', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    get(reportsHoursByProjectExportUrl($organization))->assertRedirect();

    actingAs(activeMemberOf($organization))
        ->get(reportsHoursByProjectExportUrl($organization))
        ->assertForbidden();
});

test('the export is throttled to ten requests a minute', function () {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $url = reportsHoursByProjectExportUrl($organization);

    foreach (range(1, 10) as $_) {
        actingAs($owner)->get($url)->assertOk();
    }

    actingAs($owner)->get($url)->assertTooManyRequests();
});
