<?php

declare(strict_types = 1);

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

test('8h of meetings over 40h tracked is 20 percent', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 144000);
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 28800]);

    $row = meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva');

    expect($row['meetingSeconds'])->toBe(28800)
        ->and($row['trackedSeconds'])->toBe(144000)
        ->and($row['sharePercent'])->toBe(20);
});

test('rows are ordered by share, highest first, ties by name, people without a share last', function (): void {
    foreach ([[$this->ana, 36000], [$this->bruno, 36000], [$this->carla, 36000]] as [$person, $seconds]) {
        userDashboardEntry($this->organization, $person, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), $seconds);
    }

    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 7200, $this->bruno->id => 18000, $this->carla->id => 7200]);

    expect(meetingRowNames(AppsMeetings::payload($this->owner, $this->query)))
        ->toBe(['Bruno Costa', 'Ana Silva', 'Carla Dias', 'Olivia Owner']);
});

test('someone with meetings and no tracked time has no share and is listed after real shares', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 3600, $this->bruno->id => 3600]);

    $payload = AppsMeetings::payload($this->owner, $this->query);

    expect(meetingRow($payload, 'Bruno Costa'))->toMatchArray(['meetingSeconds' => 3600, 'trackedSeconds' => 0, 'sharePercent' => null])
        ->and(meetingRowNames($payload)[0])->toBe('Ana Silva')
        ->and(array_slice(meetingRowNames($payload), -3))->toContain('Bruno Costa');
});

test('someone with tracked time and no meetings shows zero percent above the people without a share', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    AppsMeetings::fakeMeetingSeconds([$this->bruno->id => 3600]);

    $payload = AppsMeetings::payload($this->owner, $this->query);

    expect(meetingRow($payload, 'Ana Silva'))->toMatchArray(['meetingSeconds' => 0, 'sharePercent' => 0])
        ->and(array_slice(meetingRowNames($payload), 0, 2))->toBe(['Bruno Costa', 'Ana Silva']);
});

test('meetings outside tracked time can push the share above 100 percent', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 28800);
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 36000]);

    expect(meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva')['sharePercent'])->toBe(125);
});

test('the share is rounded to a whole percent', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 10800);
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 3600]);

    expect(meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva')['sharePercent'])->toBe(33);
});

test('the totals row sums the people and computes the share from the sums', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 108000);
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 18000, $this->bruno->id => 10800]);

    $total = AppsMeetings::payload($this->owner, $this->query)['meetings']['total'];

    expect($total)->toBe(['meetingSeconds' => 28800, 'trackedSeconds' => 144000, 'sharePercent' => 20]);
});

test('the totals row has no share when nobody tracked time', function (): void {
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 3600]);

    expect(AppsMeetings::payload($this->owner, $this->query)['meetings']['total']['sharePercent'])->toBeNull();
});

test('an available source with no meetings gives zero rows of meeting time, not unavailable', function (): void {
    AppsMeetings::fakeMeetingSeconds([]);

    $meetings = AppsMeetings::payload($this->owner, $this->query)['meetings'];

    expect($meetings['available'])->toBeTrue()
        ->and(array_sum(array_column($meetings['rows'], 'meetingSeconds')))->toBe(0);
});

test('a row exposes only what the table needs', function (): void {
    AppsMeetings::fakeMeetingSeconds([]);

    $row = meetingRow(AppsMeetings::payload($this->owner, $this->query), 'Ana Silva');

    expect(array_keys($row))->toBe(['userId', 'name', 'avatar', 'meetingSeconds', 'trackedSeconds', 'sharePercent']);
});

test('people without calendar data show no meeting time, no share, are listed last and stay out of the totals', function (): void {
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 36000);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 108000);
    AppsMeetings::fakeMeetingSeconds([$this->ana->id => 18000, $this->bruno->id => null, $this->carla->id => 0, $this->owner->id => 0]);

    $payload = AppsMeetings::payload($this->owner, $this->query);

    expect(meetingRow($payload, 'Bruno Costa'))->toMatchArray(['meetingSeconds' => null, 'trackedSeconds' => 108000, 'sharePercent' => null])
        ->and(meetingRowNames($payload))->toBe(['Ana Silva', 'Carla Dias', 'Olivia Owner', 'Bruno Costa'])
        ->and($payload['meetings']['total'])->toBe(['meetingSeconds' => 18000, 'trackedSeconds' => 36000, 'sharePercent' => 50]);
});
