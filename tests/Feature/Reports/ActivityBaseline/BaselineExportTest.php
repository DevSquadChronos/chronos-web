<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

use Tests\Support\ActivityBaselineReport;

/** @return array<int, array<int, string|null>> */
function baselineCsv(TestResponse $response): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $response->assertOk()->streamedContent());
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($stream);

    return $rows;
}

/** @return array{User, User, User} */
function baselineExportFixture(): array
{
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $mia     = reportsMember($organization, 'Mia Lee');
    $session = baselineSession($organization, $mia);
    trackBaseline($session, '2026-10-19', 73);
    trackActivity($session, '2026-10-19 09:00', 30, 72);
    trackActivity($session, '2026-10-19 09:30', 60, 35);
    trackActivity($session, '2026-10-19 13:10', 20, 95);

    $formula = reportsMember($organization, '=SUM(1)');
    trackActivity(baselineSession($organization, $formula), '2026-10-19 09:00', 60, 50);

    return [$owner, $mia, $formula];
}

test('the baseline export has one row per person matching the table', function (): void {
    [$owner, $mia] = baselineExportFixture();

    $rows   = ActivityBaselineReport::rows($owner);
    $miaRow = ActivityBaselineReport::rowOf($rows, $mia);
    $csv    = baselineCsv(actingAs($owner)->get(route('reports.activity-baseline.export', ['organization' => $owner->currentOrganization->slug, ...ActivityBaselineReport::MONDAY])));
    $byName = collect($csv)->keyBy(0);

    expect($csv[0])->toBe(['Person', 'Activity %', 'Normal low', 'Normal high', 'Flagged periods'])
        ->and(array_slice(array_column($csv, 0), 1))->toBe(array_map(fn(array $row): string => str_starts_with($row['name'], '=') ? "'" . $row['name'] : $row['name'], $rows))
        ->and($byName['Mia Lee'])->toBe(['Mia Lee', (string) $miaRow['activity'], (string) $miaRow['low'], (string) $miaRow['high'], '2'])
        ->and($byName["'=SUM(1)"])->toBe(["'=SUM(1)", '50', '', '', '']);
});

test('the flagged periods export has one row per stretch', function (): void {
    [$owner] = baselineExportFixture();

    $csv = baselineCsv(actingAs($owner)->get(route('reports.activity-baseline.flagged-periods.export', ['organization' => $owner->currentOrganization->slug, ...ActivityBaselineReport::MONDAY])));

    expect($csv)->toBe([
        ['Person', 'Day', 'Start', 'End', 'Activity %'],
        ['Mia Lee', '2026-10-19', '09:30', '10:30', '35'],
        ['Mia Lee', '2026-10-19', '13:10', '13:30', '95'],
    ]);
});

test('the flagged periods export leaves out people who are not selected', function (): void {
    [$owner, $mia] = baselineExportFixture();

    $leoSession = baselineSession($owner->currentOrganization, reportsMember($owner->currentOrganization, 'Leo Park'));
    trackBaseline($leoSession, '2026-10-19', 73);
    trackActivity($leoSession, '2026-10-19 11:00', 60, 20);

    $csv = baselineCsv(actingAs($owner)->get(route('reports.activity-baseline.flagged-periods.export', [
        'organization' => $owner->currentOrganization->slug,
        ...ActivityBaselineReport::MONDAY,
        'person' => [$mia->id],
    ])));

    expect($csv)->toBe([
        ['Person', 'Day', 'Start', 'End', 'Activity %'],
        ['Mia Lee', '2026-10-19', '09:30', '10:30', '35'],
        ['Mia Lee', '2026-10-19', '13:10', '13:30', '95'],
    ]);
});

test('the exports are downloads that are never cached', function (string $route, string $filename): void {
    ['owner' => $owner] = reportsOrganization();

    actingAs($owner)
        ->get(route($route, ['organization' => $owner->currentOrganization->slug, ...ActivityBaselineReport::MONDAY]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertDownload($filename);
})->with([
    'baseline'        => ['reports.activity-baseline.export', 'chronos-activity-baseline-2026-10-19-2026-10-19.csv'],
    'flagged periods' => ['reports.activity-baseline.flagged-periods.export', 'chronos-flagged-periods-2026-10-19-2026-10-19.csv'],
]);

test('a developer cannot download the exports', function (string $route): void {
    ['organization' => $organization] = reportsOrganization();

    actingAs(activeMemberOf($organization))
        ->get(route($route, ['organization' => $organization->slug]))
        ->assertForbidden();
})->with(['reports.activity-baseline.export', 'reports.activity-baseline.flagged-periods.export']);

test('the exports are throttled to ten requests a minute', function (): void {
    ['owner' => $owner] = reportsOrganization();
    $url                = route('reports.activity-baseline.export', ['organization' => $owner->currentOrganization->slug, ...ActivityBaselineReport::MONDAY]);

    foreach (range(1, 10) as $_) {
        actingAs($owner)->get($url)->assertOk();
    }

    actingAs($owner)->get($url)->assertTooManyRequests();
});

test('names with a comma or a quote survive the CSV round trip', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    trackActivity(baselineSession($organization, reportsMember($organization, 'Lee, Mia "ML"')), '2026-10-19 09:00', 10, 70);

    $csv = baselineCsv(actingAs($owner)->get(route('reports.activity-baseline.export', ['organization' => $owner->currentOrganization->slug, ...ActivityBaselineReport::MONDAY])));

    expect(array_column($csv, 0))->toContain('Lee, Mia "ML"');
});
