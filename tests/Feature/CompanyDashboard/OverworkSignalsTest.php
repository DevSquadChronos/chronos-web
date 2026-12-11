<?php

declare(strict_types = 1);

use App\Enums\TimeEntrySource;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-06 23:59:00', 'UTC'));
});

test('counts people averaging over 45 hours a week', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $heavy        = activeMemberOf($organization);
    $normal       = activeMemberOf($organization);

    foreach (range(2, 6) as $day) {
        userDashboardEntry($organization, $heavy, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), (int) (9.5 * 3600));
        userDashboardEntry($organization, $normal, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), 8 * 3600);
    }

    $payload = companyDashboardSlot($owner, 'overwork', ['period' => 'week']);

    expect($payload['over45h'])->toBe(1);
});

test('counts people over 45 hours in one week of a month that ends in a partial week', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 23:59:00', 'UTC'));

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $heavy        = activeMemberOf($organization);
    $normal       = activeMemberOf($organization);

    foreach (['02', '03', '04', '05', '06', '09', '10'] as $day) {
        userDashboardEntry($organization, $heavy, CarbonImmutable::parse("2026-11-{$day} 08:00", 'UTC'), 10 * 3600);
        userDashboardEntry($organization, $normal, CarbonImmutable::parse("2026-11-{$day} 08:00", 'UTC'), 8 * 3600);
    }

    $payload = companyDashboardSlot($owner, 'overwork', ['period' => 'month']);

    expect($payload['over45h'])->toBe(1);
});

test('ignores PTO entries in every overwork signal', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $onLeave      = activeMemberOf($organization);

    foreach (range(2, 6) as $day) {
        userDashboardEntry($organization, $onLeave, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), 8 * 3600);
    }

    // A Saturday PTO, and a weekday PTO that would push the week to 48 hours.
    userDashboardEntry($organization, $onLeave, CarbonImmutable::parse('2026-11-07 00:00', 'UTC'), 8 * 3600, ['source' => TimeEntrySource::Pto]);
    userDashboardEntry($organization, $onLeave, CarbonImmutable::parse('2026-11-02 00:00', 'UTC'), 8 * 3600, ['source' => TimeEntrySource::Pto]);

    $payload = companyDashboardSlot($owner, 'overwork', ['period' => 'week']);

    expect($payload['over45h'])->toBe(0)
        ->and($payload['weekends'])->toBe(0)
        ->and($payload['lateNights'])->toBe(0);
});

test('counts people tracking on weekends in their own timezone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $tokyo        = activeMemberOf($organization);
    $tokyo->update(['timezone' => 'Asia/Tokyo']);
    $utc = activeMemberOf($organization);

    // Friday 20:00 UTC is Saturday 05:00 in Tokyo.
    userDashboardEntry($organization, $tokyo, CarbonImmutable::parse('2026-11-06 20:00', 'UTC'), 3600);
    userDashboardEntry($organization, $utc, CarbonImmutable::parse('2026-11-06 10:00', 'UTC'), 3600);

    expect(companyDashboardSlot($owner, 'overwork')['weekends'])->toBe(1);
});

test('counts people tracking after 9 pm on three days of the same week, grouped by team', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $nightOwl     = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $twoNights    = activeMemberOf($organization);

    foreach (['02', '03', '04'] as $day) {
        userDashboardEntry($organization, $nightOwl, CarbonImmutable::parse("2026-11-{$day} 20:30", 'UTC'), 3600);
    }

    foreach (['02', '03'] as $day) {
        userDashboardEntry($organization, $twoNights, CarbonImmutable::parse("2026-11-{$day} 20:30", 'UTC'), 3600);
    }

    userDashboardEntry($organization, $twoNights, CarbonImmutable::parse('2026-11-04 19:00', 'UTC'), 3600);

    $payload = companyDashboardSlot($owner, 'overwork', ['period' => 'week']);

    expect($payload['lateNights'])->toBe(1)
        ->and($payload['byTeam'])->toBe([['slug' => DefaultOrganizationRoles::MANAGER, 'name' => 'Product Manager', 'people' => 1]]);
});

test('counts work before 5 am as part of the previous night', function (): void {
    $owner         = User::factory()->withOrganization()->create();
    $organization  = $owner->currentOrganization;
    $afterMidnight = activeMemberOf($organization);
    $splitNights   = activeMemberOf($organization);
    $earlyBird     = activeMemberOf($organization);

    foreach (['03', '04', '05'] as $day) {
        userDashboardEntry($organization, $afterMidnight, CarbonImmutable::parse("2026-11-{$day} 00:30", 'UTC'), (int) (2.5 * 3600));
        userDashboardEntry($organization, $earlyBird, CarbonImmutable::parse("2026-11-{$day} 05:00", 'UTC'), 3600);
    }

    // Two nights, each paused around midnight: Nov 2 and Nov 3 only.
    foreach (['2026-11-02 22:00', '2026-11-03 00:30', '2026-11-03 22:00', '2026-11-04 00:30'] as $start) {
        userDashboardEntry($organization, $splitNights, CarbonImmutable::parse($start, 'UTC'), 3600);
    }

    $payload = companyDashboardSlot($owner, 'overwork', ['period' => 'week']);

    expect($payload['lateNights'])->toBe(1);
});
