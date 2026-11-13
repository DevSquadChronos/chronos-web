<?php

declare(strict_types = 1);

use App\Models\GoogleCalendarConnection;
use Carbon\CarbonImmutable;
use Tests\Support\AppsMeetings;

/**
 * @param array<string, mixed> $payload
 * @return array<int, string>
 */
function meetingRowNames(array $payload): array
{
    return array_column($payload['meetings']['rows'], 'name');
}

/**
 * @param array<string, mixed> $payload
 * @return array<string, mixed>
 */
function meetingRow(array $payload, string $name): array
{
    return collect($payload['meetings']['rows'])->firstWhere('name', $name);
}

beforeEach(function (): void {
    ['owner' => $this->owner, 'organization' => $this->organization] = reportsOrganization();

    $this->ana   = reportsMember($this->organization, 'Ana Silva');
    $this->bruno = reportsMember($this->organization, 'Bruno Costa');
    $this->carla = reportsMember($this->organization, 'Carla Dias');

    $this->query = ['period' => 'this-month'];
});

test('1h of meetings over 5h tracked is 20 percent', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 18000);
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 09:00:00', 60);

    $row = meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva');

    expect($row['meetingSeconds'])->toBe(3600)
        ->and($row['trackedSeconds'])->toBe(18000)
        ->and($row['sharePercent'])->toBe(20);
});

test('rows are ordered by share, highest first, ties by name, people without a share last', function (): void {
    foreach ([[$this->ana, 24], [$this->bruno, 60], [$this->carla, 24]] as [$person, $minutes]) {
        userDashboardEntry($this->organization, $person, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 7200);
        AppsMeetings::recordMeeting($this->organization, $person, '2026-10-21 08:30:00', $minutes);
    }

    expect(meetingRowNames(AppsMeetings::payload($this->owner, $this->query)))
        ->toBe(['Bruno Costa', 'Ana Silva', 'Carla Dias', 'Olivia Owner']);
});

test('minutes flagged outside tracked time are not meeting time, so someone with no tracked time has no share', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 09:00:00', 60);
    AppsMeetings::recordMeeting($this->organization, $this->bruno, '2026-10-21 09:00:00', 60);

    $payload = AppsMeetings::payload($this->owner, $this->query);

    expect(meetingRow($payload, 'Bruno Costa'))->toMatchArray(['meetingSeconds' => 0, 'trackedSeconds' => 0, 'sharePercent' => null])
        ->and(meetingRowNames($payload)[0])->toBe('Ana Silva')
        ->and(array_slice(meetingRowNames($payload), -3))->toContain('Bruno Costa');
});

test('someone with tracked time and no meetings shows zero percent above the people without a share', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    AppsMeetings::recordMeeting($this->organization, $this->bruno, '2026-10-21 09:00:00', 60);

    $payload = AppsMeetings::payload($this->owner, $this->query);

    expect(meetingRow($payload, 'Ana Silva'))->toMatchArray(['meetingSeconds' => 0, 'sharePercent' => 0])
        ->and(array_slice(meetingRowNames($payload), 0, 2))->toBe(['Bruno Costa', 'Ana Silva']);
});

test('meeting time never exceeds tracked time, so the share never passes 100 percent', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 90);
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 08:00:00', 2);

    expect(meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva'))
        ->toMatchArray(['meetingSeconds' => 90, 'trackedSeconds' => 90, 'sharePercent' => 100]);
});

test('the share is rounded to a whole percent', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 10800);
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 08:30:00', 60);

    expect(meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva')['sharePercent'])->toBe(33);
});

test('the totals row sums the people and computes the share from the sums', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 7200);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 21600);
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 08:30:00', 60);
    AppsMeetings::recordMeeting($this->organization, $this->bruno, '2026-10-21 08:30:00', 36);

    $total = AppsMeetings::payload($this->owner, $this->query)['meetings']['total'];

    expect($total)->toBe(['meetingSeconds' => 5760, 'trackedSeconds' => 28800, 'sharePercent' => 20]);
});

test('the totals row has no share when nobody tracked time', function (): void {
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 09:00:00', 60);

    $total = AppsMeetings::payload($this->owner, $this->query)['meetings']['total'];

    expect($total)->toBe(['meetingSeconds' => 0, 'trackedSeconds' => 0, 'sharePercent' => null]);
});

test('with no flagged minutes everyone shows zero meeting time, never unavailable', function (): void {
    $meetings = AppsMeetings::payload($this->owner, $this->query)['meetings'];

    expect(array_keys($meetings))->toBe(['rows', 'total'])
        ->and(array_sum(array_column($meetings['rows'], 'meetingSeconds')))->toBe(0);
});

test('Meeting time does not need a Google Calendar connection', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 7200);
    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 08:30:00', 30);

    expect(GoogleCalendarConnection::query()->count())->toBe(0)
        ->and(meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva')['meetingSeconds'])->toBe(1800);
});

test('a row exposes only what the table needs', function (): void {
    $row = meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva');

    expect(array_keys($row))->toBe(['userId', 'name', 'avatar', 'meetingSeconds', 'trackedSeconds', 'sharePercent']);
});
