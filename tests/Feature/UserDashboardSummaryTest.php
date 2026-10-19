<?php

declare(strict_types = 1);

use App\Models\Activity;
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

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('tracked time sums the user own entries that start in the window', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 10:00'), 1800);

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(5400);
});

test('another member entries in the same organization are excluded', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $teammate, summaryLocal('2026-10-07 08:00'), 7200);

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(3600);
});

test('soft-deleted entries are excluded', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    $deleted = userDashboardEntry($organization, $user, summaryLocal('2026-10-07 10:00'), 1800);

    $organization->run(fn() => $deleted->delete());

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(3600);
});

test('an entry reduced by deleted screencasts counts its reduced value', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600, ['tracked_seconds' => 3000]);

    expect(userDashboardSlot($user, 'summary')['trackedSeconds'])->toBe(3000);
});

test('week and month to date start on local Monday and on the local first of the month', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 09:00'), 100);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-05 00:00'), 200);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-04 23:59'), 400);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-01 00:00'), 800);
    userDashboardEntry($organization, $user, summaryLocal('2026-09-30 23:59'), 1600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-08 00:00'), 3200);

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(100)
        ->and($summary['weekSeconds'])->toBe(100 + 200)
        ->and($summary['monthSeconds'])->toBe(100 + 200 + 400 + 800);
});

test('week and month to date ignore the selected period', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 09:00'), 100);
    userDashboardEntry($organization, $user, summaryLocal('2026-09-20 09:00'), 200);

    $summary = userDashboardSlot($user, 'summary', ['period' => 'range', 'start' => '2026-09-20', 'end' => '2026-09-20']);

    expect($summary['trackedSeconds'])->toBe(200)
        ->and($summary['weekSeconds'])->toBe(100)
        ->and($summary['monthSeconds'])->toBe(100);
});

test('manual time counts only manually adjusted entries', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 10:00'), 900, ['manually_adjusted_at' => now()]);

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(4500)
        ->and($summary['manualSeconds'])->toBe(900);
});

test('idle time is one minute per idle activity sample of the user own sessions in the window', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 3600);

    $organization->run(function () use ($user, $teammate) {
        $session      = TrackingSession::factory()->startedBy($user)->create();
        $otherSession = TrackingSession::factory()->startedBy($teammate)->create();

        foreach (['08:01', '08:02', '08:03'] as $minute) {
            Activity::factory()->forSession($session)->idle()->at(summaryLocal("2026-10-07 {$minute}"))->create();
        }

        Activity::factory()->forSession($session)->active()->at(summaryLocal('2026-10-07 08:04'))->create();
        Activity::factory()->forSession($session)->active()->at(summaryLocal('2026-10-07 08:05'))->create();
        Activity::factory()->forSession($otherSession)->idle()->at(summaryLocal('2026-10-07 08:01'))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-06 23:59'))->create();
        Activity::factory()->forSession($session)->idle()->at(summaryLocal('2026-10-08 00:00'))->create();
    });

    expect(userDashboardSlot($user, 'summary')['idleSeconds'])->toBe(180);
});

test('idle time never exceeds tracked time', function () {
    $user         = summaryUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, summaryLocal('2026-10-07 08:00'), 100);

    $organization->run(function () use ($user) {
        $session = TrackingSession::factory()->startedBy($user)->create();

        foreach (['08:01', '08:02', '08:03'] as $minute) {
            Activity::factory()->forSession($session)->idle()->at(summaryLocal("2026-10-07 {$minute}"))->create();
        }
    });

    $summary = userDashboardSlot($user, 'summary');

    expect($summary['trackedSeconds'])->toBe(100)
        ->and($summary['idleSeconds'])->toBe(100);
});

test('a window with no data returns zeros', function () {
    $user = summaryUser();

    expect(userDashboardSlot($user, 'summary'))->toBe([
        'trackedSeconds' => 0,
        'weekSeconds'    => 0,
        'monthSeconds'   => 0,
        'manualSeconds'  => 0,
        'idleSeconds'    => 0,
    ]);
});
