<?php

declare(strict_types = 1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\ActivityBaselineReport;

function miaMonday(): array
{
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $mia                                                 = reportsMember($organization, 'Mia Lee');
    $session                                             = baselineSession($organization, $mia);

    trackBaseline($session, '2026-10-19', 73);

    return [$owner, $mia, $session];
}

test('every stretch of 20 minutes or more outside the normal range is its own flagged period, and a 10-minute pause is not', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 09:00', 30, 72);
    trackActivity($session, '2026-10-19 09:30', 60, 35);
    trackActivity($session, '2026-10-19 10:30', 70, 72);
    trackActivity($session, '2026-10-19 11:40', 10, 20);
    trackActivity($session, '2026-10-19 11:50', 80, 72);
    trackActivity($session, '2026-10-19 13:10', 90, 33);
    trackActivity($session, '2026-10-19 14:40', 20, 72);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia);

    expect(ActivityBaselineReport::periods($row))->toBe([
        ['date' => '2026-10-19', 'start' => '09:30', 'end' => '10:30', 'activity' => 35],
        ['date' => '2026-10-19', 'start' => '13:10', 'end' => '14:40', 'activity' => 33],
    ])
        ->and(array_column($row['flaggedPeriods'], 'direction'))->toBe(['below', 'below'])
        ->and($row['days'])->toBe([['date' => '2026-10-19', 'activity' => 55, 'flagged' => true]]);
});

test('a 20-minute stretch exactly on the edge of the normal range is not flagged', function (int $activity, int $periods): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 09:00', 20, $activity);

    expect(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia)['flaggedPeriods'])->toHaveCount($periods);
})->with([
    'low edge 65'  => [65, 0],
    'below 64'     => [64, 1],
    'high edge 81' => [81, 0],
    'above 82'     => [82, 1],
]);

test('activity above the normal range is flagged as above usual', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 10:00', 30, 95);

    $period = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia)['flaggedPeriods'][0];

    expect($period)->toMatchArray(['start' => '10:00', 'end' => '10:30', 'activity' => 95, 'direction' => 'above']);
});

test('a gap with the timer stopped splits a stretch in two', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 13:10', 30, 33);
    trackActivity($session, '2026-10-19 13:50', 30, 33);

    expect(ActivityBaselineReport::periods(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia)))->toBe([
        ['date' => '2026-10-19', 'start' => '13:10', 'end' => '13:40', 'activity' => 33],
        ['date' => '2026-10-19', 'start' => '13:50', 'end' => '14:20', 'activity' => 33],
    ]);
});

test('a person without a baseline gets no flagged periods', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $bruno                                               = reportsMember($organization, 'Bruno');

    trackActivity(baselineSession($organization, $bruno), '2026-10-19 09:00', 60, 10);

    expect(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $bruno)['flaggedPeriods'])->toBe([]);
});

test('blocks and days follow the person timezone, not the viewer timezone', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $owner->update(['timezone' => 'America/Sao_Paulo']);
    $kenji = reportsMember($organization, 'Kenji');
    $kenji->update(['timezone' => 'Asia/Tokyo']);
    $session = baselineSession($organization, $kenji);

    trackBaseline($session, '2026-10-19', 70, timezone: 'Asia/Tokyo');
    trackActivity($session, '2026-10-19 10:00', 20, 30, 'Asia/Tokyo');

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows(User::query()->findOrFail($owner->id)), $kenji);

    expect($row['timezone'])->toBe('Asia/Tokyo')
        ->and($row['usual'])->toBe(70)
        ->and(ActivityBaselineReport::periods($row))->toBe([
            ['date' => '2026-10-19', 'start' => '10:00', 'end' => '10:20', 'activity' => 30],
        ]);
});

test('a low stretch across the autumn clock change is split into two valid windows', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC'));
    $ana = reportsMember($organization, 'Ana');
    $ana->update(['timezone' => 'America/New_York']);
    $session = baselineSession($organization, $ana);

    trackBaseline($session, '2026-11-01', 73, timezone: 'America/New_York');
    trackActivity($session, '2026-11-01 05:40:00', 40, 20);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner, ['period' => 'range', 'start' => '2026-11-01', 'end' => '2026-11-01']), $ana);

    expect(ActivityBaselineReport::periods($row))->toBe([
        ['date' => '2026-11-01', 'start' => '01:40', 'end' => '02:00', 'activity' => 20],
        ['date' => '2026-11-01', 'start' => '01:00', 'end' => '01:20', 'activity' => 20],
    ])
        ->and(array_column($row['flaggedPeriods'], 'offset'))->toBe(['-04:00', '-05:00']);
});

test('two short dips split by a block inside the range are not flagged', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 09:00', 10, 20);
    trackActivity($session, '2026-10-19 09:10', 10, 72);
    trackActivity($session, '2026-10-19 09:20', 10, 20);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia);

    expect($row['flaggedPeriods'])->toBe([])
        ->and($row['days'][0]['flagged'])->toBeFalse()
        ->and($row['activity'])->toBe(37);
});

test('a 15-minute pause kept as work spans two blocks and is flagged', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 09:00', 60, 72);
    trackActivity($session, '2026-10-19 10:00', 15, 0);
    trackActivity($session, '2026-10-19 10:15', 45, 72);

    expect(ActivityBaselineReport::periods(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia)))->toBe([
        ['date' => '2026-10-19', 'start' => '10:00', 'end' => '10:20', 'activity' => 18],
    ]);
});

test('a short timer session is not flagged even when it touches two blocks', function (string $from, int $minutes): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, "2026-10-19 {$from}", $minutes, 0);

    expect(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia)['flaggedPeriods'])->toBe([]);
})->with([
    '4 minutes across 10:20' => ['10:18', 4],
    '15 minutes from 10:00'  => ['10:00', 15],
]);

test('minutes the person discarded from tracked time are ignored', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 09:00', 60, 72);
    untrackedActivity($session, '2026-10-19 10:00', 30, 0);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia);

    expect($row['flaggedPeriods'])->toBe([])
        ->and($row['activity'])->toBe(72);
});

test('a manual entry over minutes the person discarded does not bring them back', function (): void {
    [$owner, $mia, $session] = miaMonday();

    trackActivity($session, '2026-10-19 09:00', 60, 72);
    untrackedActivity($session, '2026-10-19 10:00', 40, 0);
    userDashboardEntry($owner->currentOrganization, $mia, CarbonImmutable::parse('2026-10-19 10:00:00', 'UTC'), 40 * 60, ['manually_adjusted_at' => now()]);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $mia);

    expect($row['flaggedPeriods'])->toBe([])
        ->and($row['activity'])->toBe(72);
});
