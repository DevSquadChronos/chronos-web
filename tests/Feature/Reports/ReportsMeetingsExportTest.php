<?php

declare(strict_types = 1);

use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

use Tests\Support\AppsMeetings;

/** @return array<int, array<int, string|null>> */
function meetingsCsvRows(TestResponse $response): array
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

/** @param array<string, mixed> $query */
function meetingsExportUrl(App\Models\Organization $organization, array $query = []): string
{
    return route('reports.apps-meetings.export', ['organization' => $organization->slug, 'period' => 'this-month', ...$query]);
}

beforeEach(function (): void {
    ['owner' => $this->owner, 'organization' => $this->organization] = reportsOrganization();

    $this->ana   = reportsMember($this->organization, 'Ana Silva');
    $this->bruno = reportsMember($this->organization, 'Bruno Costa');

    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 18000);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 7200);

    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 09:00:00', 60);
    AppsMeetings::recordMeeting($this->organization, $this->bruno, '2026-10-21 08:30:00', 60);
});

test('the csv has the same rows, order and totals as the table', function (): void {
    $table = AppsMeetings::payload($this->owner, ['period' => 'this-month'])['meetings'];

    $response = actingAs($this->owner)->get(meetingsExportUrl($this->organization))->assertOk();
    $csv      = meetingsCsvRows($response);

    expect($csv[0])->toBe(['Person', 'Meetings', 'Tracked', 'Share of tracked'])
        ->and(array_column(array_slice($csv, 1, -1), 0))->toBe(array_column($table['rows'], 'name'))
        ->and($csv[1])->toBe(['Bruno Costa', '1h 00m', '2h 00m', '50%'])
        ->and($csv[2])->toBe(['Ana Silva', '1h 00m', '5h 00m', '20%'])
        ->and($csv[3])->toBe(['Olivia Owner', '0h 00m', '0h 00m', ''])
        ->and(end($csv))->toBe(['Total', '2h 00m', '7h 00m', '29%']);
});

test('the csv is a no-store download', function (): void {
    $response = actingAs($this->owner)->get(meetingsExportUrl($this->organization))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toContain('meetings-2026-10-01-2026-10-29.csv');
});

test('the filters limit the csv rows', function (): void {
    $response = actingAs($this->owner)->get(meetingsExportUrl($this->organization, ['person' => [$this->ana->id]]));

    expect(array_column(array_slice(meetingsCsvRows($response), 1, -1), 0))->toBe(['Ana Silva']);
});

test('the export downloads with zero meeting time when no call was flagged in the period', function (): void {
    $csv = meetingsCsvRows(actingAs($this->owner)->get(meetingsExportUrl($this->organization, ['period' => 'yesterday']))->assertOk());

    expect(end($csv))->toBe(['Total', '0h 00m', '0h 00m', '']);
});

test('a person whose name looks like a formula is neutralized', function (): void {
    $this->ana->update(['name' => '=HYPERLINK("http://evil")']);

    $response = actingAs($this->owner)->get(meetingsExportUrl($this->organization));

    expect(array_column(meetingsCsvRows($response), 0))->toContain('\'=HYPERLINK("http://evil")')
        ->and(array_column(meetingsCsvRows($response), 0))->not->toContain('=HYPERLINK("http://evil")');
});

test('the eleventh export within a minute is throttled', function (): void {
    foreach (range(1, 10) as $ignored) {
        actingAs($this->owner)->get(meetingsExportUrl($this->organization))->assertOk();
    }

    actingAs($this->owner)->get(meetingsExportUrl($this->organization))->assertTooManyRequests();
});

test('a viewer without the reports permission gets 403', function (): void {
    $member = reportsMember($this->organization, 'Plain Member', DefaultOrganizationRoles::MEMBER);
    $member->update(['current_organization_id' => $this->organization->id]);

    actingAs($member)->get(meetingsExportUrl($this->organization))->assertForbidden();
});

test('minutes flagged outside tracked time never reach the csv', function (): void {
    AppsMeetings::recordMeeting($this->organization, $this->owner, '2026-10-21 09:00:00', 60);

    $csv = meetingsCsvRows(actingAs($this->owner)->get(meetingsExportUrl($this->organization))->assertOk());

    expect($csv[3])->toBe(['Olivia Owner', '0h 00m', '0h 00m', ''])
        ->and(end($csv))->toBe(['Total', '2h 00m', '7h 00m', '29%']);
});
