<?php

declare(strict_types = 1);

use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

test('tracked hours and average per person per working day are compared with the previous period', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $ana          = activeMemberOf($organization);
    $bruno        = activeMemberOf($organization);

    // This month: 1–5 Nov, 4 weekdays. Ana 8h, Bruno 4h -> 12h / (2 people * 4 days) = 1h30m.
    userDashboardEntry($organization, $ana, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 8 * 3600);
    userDashboardEntry($organization, $bruno, CarbonImmutable::parse('2026-11-04 09:00', 'UTC'), 4 * 3600);
    // Previous: same span of last month, 1–5 Oct, 3 weekdays (Thu, Fri, Mon). Ana 10h -> 10h / (1 * 3) = 3h20m.
    userDashboardEntry($organization, $ana, CarbonImmutable::parse('2026-10-02 09:00', 'UTC'), 10 * 3600);

    $kpis = companyDashboardSlot($owner, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(12 * 3600)
        ->and($kpis['trackedChange'])->toBe(['value' => 20, 'direction' => 'up'])
        ->and($kpis['avgPerPersonDaySeconds'])->toBe(5400)
        ->and($kpis['avgPerPersonChange'])->toBe(['value' => 110, 'direction' => 'down']);
});

test('idle time is a share of tracked time and its change is in percentage points', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $ana          = activeMemberOf($organization);

    userDashboardEntry($organization, $ana, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 3600);
    activitySamples($organization, $ana, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 6, active: false);

    $kpis = companyDashboardSlot($owner, 'kpis');

    expect($kpis['idlePercent'])->toBe(10)
        ->and($kpis['idleChange'])->toBeNull();
});

test('tracking now counts people with a live running session out of active members', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $running      = activeMemberOf($organization);
    $paused       = activeMemberOf($organization);
    $stale        = activeMemberOf($organization);

    $organization->run(function () use ($running, $paused, $stale): void {
        TrackingSession::factory()->startedBy($running)->syncedAt(now())->create();
        TrackingSession::factory()->startedBy($paused)->paused()->syncedAt(now())->create();
        TrackingSession::factory()->startedBy($stale)->syncedAt(now()->subHour())->create();
    });

    $kpis = companyDashboardSlot($owner, 'kpis');

    expect($kpis['trackingNow'])->toBe(1)
        ->and($kpis['activeMembers'])->toBe(4);
});

test('the team filter limits every KPI to members of that role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    userDashboardEntry($organization, $developer, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 3600);
    userDashboardEntry($organization, $manager, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 7200);

    $kpis = companyDashboardSlot($owner, 'kpis', ['role' => DefaultOrganizationRoles::MANAGER]);

    expect($kpis['trackedSeconds'])->toBe(7200)
        ->and($kpis['activeMembers'])->toBe(1);
});

test('nothing tracked gives zeros and no comparison', function (): void {
    $owner = User::factory()->withOrganization()->create();

    $kpis = companyDashboardSlot($owner, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(0)
        ->and($kpis['trackedChange'])->toBeNull()
        ->and($kpis['avgPerPersonDaySeconds'])->toBe(0)
        ->and($kpis['idlePercent'])->toBe(0);
});
