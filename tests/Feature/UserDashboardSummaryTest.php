<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function summaryLocal(string $localDateTime): CarbonImmutable
{
    return CarbonImmutable::parse($localDateTime, 'America/Sao_Paulo')->utc();
}

function summaryUser(): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('tracked time sums the user own entries that start in the window', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 10:00'), 1800);

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(5400);
});

test('another member entries in the same organization are excluded', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $teammate, summaryLocal('2026-10-07 08:00'), 7200);

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(3600);
});

test('soft-deleted entries are excluded', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    $deleted = userDashboardEntry($organization, $user, summaryLocal('2026-10-07 10:00'), 1800);

    $organization->run(fn() => $deleted->delete());

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(3600);
});

test('an entry reduced by deleted screencasts counts its reduced value', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600, ['tracked_seconds' => 3000]);

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(3000);
});

test('week to date starts on local Monday', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 09:00'), 100);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-05 00:00'), 200);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-04 23:59'), 400);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-08 00:00'), 3200);

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(100)
        ->and($summary['weekSeconds'])->toBe(100 + 200)
        ->and($summary)->not->toHaveKey('monthSeconds');
});

test('week to date ignores the selected period', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 09:00'), 100);
    userDashboardEntry($organization, $user, summaryLocal('2026-09-20 09:00'), 200);

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-09-20', 'end' => '2026-09-20']);

    expect($summary['trackedSeconds'])->toBe(200)
        ->and($summary['weekSeconds'])->toBe(100)
        ->and($summary)->not->toHaveKey('monthSeconds');
});

test('the daily average divides tracked time by the local days with tracked time', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-01 09:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-03 09:00'), 1801);

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-07']);

    expect($summary['trackedSeconds'])->toBe(5401)
        ->and($summary['dailyAverageSeconds'])->toBe(intdiv(5401, 2));
});

test('entries on the same local day count as one day for the daily average', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-02 09:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-02 14:00'), 1800);

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-07']);

    expect($summary['dailyAverageSeconds'])->toBe(5400);
});

test('an entry late in the local evening counts on its local day for the daily average', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-02 09:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-02 22:00'), 1800);

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-07']);

    expect($summary['dailyAverageSeconds'])->toBe(5400);
});

test('an entry with no tracked seconds does not count as a day for the daily average', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-02 09:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-03 09:00'), 1800, ['tracked_seconds' => 0]);

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-07']);

    expect($summary['dailyAverageSeconds'])->toBe(3600);
});

test('the daily average is zero when nothing was tracked', function (): void {
    $user = summaryUser();

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-07']);

    expect($summary['dailyAverageSeconds'])->toBe(0);
});

test('108h 14m over 23 tracked days averages 16940 seconds', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    foreach (range(1, 23) as $day) {
        userDashboardEntry($organization, $user, summaryLocal(sprintf('2026-09-%02d 09:00', $day)), $day === 1 ? 389640 - 22 * 16000 : 16000);
    }

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-09-01', 'end' => '2026-09-30']);

    expect($summary['trackedSeconds'])->toBe(389640)
        ->and($summary['dailyAverageSeconds'])->toBe(16940);
});

test('manual time counts only manually adjusted entries', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 10:00'), 900, ['manually_adjusted_at' => now()]);

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(4500)
        ->and($summary['manualSeconds'])->toBe(900);
});

test('idle time derives partial idle per minute from the activity percentages', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);

    $organization->run(function () use ($user, $teammate): void {
        $session      = TrackingSession::factory()->startedBy($user)->create();
        $otherSession = TrackingSession::factory()->startedBy($teammate)->create();

        $samples = [
            '08:01' => [0, 0],
            '08:02' => [50, 33],
            '08:03' => [100, 0],
            '08:04' => [20, 10],
        ];

        foreach ($samples as $minute => [$mouse, $keyboard]) {
            Activity::factory()->forSession($session)->at(summaryLocal("2026-10-07 {$minute}"))->create([
                'mouse_activity_percent'    => $mouse,
                'keyboard_activity_percent' => $keyboard,
            ]);
        }

        Activity::factory()->forSession($otherSession)->idle()->at(summaryLocal('2026-10-07 08:01'))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-06 23:59'))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-08 00:00'))->create();
    });

    expect(userDashboardSlot($user, 'summary')['idleSeconds'])->toBe(138);
});

test('idle time rounds a partial minute to the nearest second', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);

    $organization->run(function () use ($user): void {
        $session = TrackingSession::factory()->startedBy($user)->create();

        Activity::factory()->forSession($session)->at(summaryLocal('2026-10-07 08:01'))->create([
            'mouse_activity_percent'    => 17,
            'keyboard_activity_percent' => 17,
        ]);
    });

    expect(userDashboardSlot($user, 'summary')['idleSeconds'])->toBe(50);
});

test('idle time counts only activity inside the user tracked intervals', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 600);
    $deleted = userDashboardEntry($organization, $user, summaryLocal('2026-10-07 09:00'), 600);
    $organization->run(fn() => $deleted->delete());

    $organization->run(function () use ($user): void {
        $session = TrackingSession::factory()->startedBy($user)->create();

        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-07 08:05'))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-07 08:30'))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-07 09:05'))->create();
    });

    expect(userDashboardSlot($user, 'summary')['idleSeconds'])->toBe(60);
});

test('idle time never exceeds tracked time', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 90);

    $organization->run(function () use ($user): void {
        $session = TrackingSession::factory()->startedBy($user)->create();

        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-07 08:00')->addSeconds(30))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-07 08:01'))->create();
    });

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(90)
        ->and($summary['idleSeconds'])->toBe(90);
});

test('a running entry counts its elapsed time so its idle reflects in real time', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    $organization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->open()->create([
            'started_at' => summaryLocal('2026-10-07 08:00'),
        ]);

        $session = TrackingSession::factory()->startedBy($user)->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-07 09:00'))->create();
    });

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(4 * 3600)
        ->and($summary['idleSeconds'])->toBe(60);
});

test('a window with no data returns zeros', function (): void {
    $user = summaryUser();

    expect(userDashboardSlot($user, 'summary'))->toBe([
        'trackedSeconds'      => 0,
        'weekSeconds'         => 0,
        'dailyAverageSeconds' => 0,
        'manualSeconds'       => 0,
        'idleSeconds'         => 0,
        'meetingSeconds'      => 0,
    ]);
});

test('meeting time sums the flagged minutes inside the selected period only', function (): void {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-06 08:00'), 3600);

    $organization->run(function () use ($user): void {
        $session = TrackingSession::factory()->startedBy($user)->create();

        foreach (range(1, 20) as $minute) {
            Activity::factory()->forSession($session)->idle()->inMeeting()->at(summaryLocal('2026-10-07 08:00')->addMinutes($minute))->create();
        }

        foreach (range(1, 5) as $minute) {
            Activity::factory()->forSession($session)->idle()->inMeeting()->at(summaryLocal('2026-10-06 08:00')->addMinutes($minute))->create();
        }
    });

    expect(userDashboardSlot($user, 'summary')['meetingSeconds'])->toBe(1200)
        ->and(userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-10-06', 'end' => '2026-10-06'])['meetingSeconds'])->toBe(300);
});
