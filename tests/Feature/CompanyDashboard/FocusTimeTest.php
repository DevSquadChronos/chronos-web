<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 23:00:00', 'UTC'));
});

test('focus is the longest uninterrupted active block per day, averaged per person and team', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    // Developer, 3 Nov: 30 active, 1 idle (breaks the block), 50 active -> longest 50m.
    $session = activitySamples($organization, $developer, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 30);
    activitySamples($organization, $developer, CarbonImmutable::parse('2026-11-03 09:30', 'UTC'), 1, active: false, session: $session);
    activitySamples($organization, $developer, CarbonImmutable::parse('2026-11-03 09:31', 'UTC'), 50, session: $session);
    // Developer, 4 Nov: 20 active, a 10-minute gap, 10 active -> longest 20m. Average (50 + 20) / 2 = 35m.
    $next = activitySamples($organization, $developer, CarbonImmutable::parse('2026-11-04 09:00', 'UTC'), 20);
    activitySamples($organization, $developer, CarbonImmutable::parse('2026-11-04 09:30', 'UTC'), 10, session: $next);
    // Manager, 3 Nov: 15 active -> 15m.
    activitySamples($organization, $manager, CarbonImmutable::parse('2026-11-03 14:00', 'UTC'), 15);

    $payload = companyDashboardSlot($owner, 'focus');

    expect($payload['companyAverageSeconds'])->toBe(25 * 60)
        ->and($payload['change'])->toBeNull()
        ->and($payload['byTeam'])->toBe([
            ['slug' => DefaultOrganizationRoles::MEMBER, 'name' => 'Developer', 'averageSeconds' => 35 * 60],
            ['slug' => DefaultOrganizationRoles::MANAGER, 'name' => 'Product Manager', 'averageSeconds' => 15 * 60],
        ]);
});

test('focus is compared with the previous period in minutes', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    activitySamples($organization, $member, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 40);
    activitySamples($organization, $member, CarbonImmutable::parse('2026-10-02 09:00', 'UTC'), 30);

    expect(companyDashboardSlot($owner, 'focus')['change'])->toBe(['value' => 10, 'direction' => 'up']);
});

test('no activity means no focus figure', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect(companyDashboardSlot($owner, 'focus')['companyAverageSeconds'])->toBeNull();
});

test('a run that crosses midnight counts whole on the day it started', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    // 2 Nov 23:30 to 3 Nov 00:30: started before the window, so it is left out, not clipped to its last 30 minutes.
    activitySamples($organization, $member, CarbonImmutable::parse('2026-11-02 23:30', 'UTC'), 60);
    // 4 Nov 23:50 to 5 Nov 00:30: a 40-minute run of 4 Nov, not 10 minutes on the 4th and 30 on the 5th.
    activitySamples($organization, $member, CarbonImmutable::parse('2026-11-04 23:50', 'UTC'), 40);

    $payload = companyDashboardSlot($owner, 'focus', ['period' => 'range', 'start' => '2026-11-03', 'end' => '2026-11-04']);

    expect($payload['companyAverageSeconds'])->toBe(40 * 60);
});

test('runs fall on the day they start in the viewer\'s timezone, not the person\'s', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'America/Denver']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'Asia/Kolkata']);

    // 4 Nov 05:00 UTC is 3 Nov 22:00 in Denver (and already 4 Nov in Kolkata); 4 Nov 15:00 UTC is 4 Nov in Denver.
    activitySamples($organization, $member, CarbonImmutable::parse('2026-11-04 05:00', 'UTC'), 30);
    activitySamples($organization, $member, CarbonImmutable::parse('2026-11-04 15:00', 'UTC'), 10);

    $payload = companyDashboardSlot($owner, 'focus', ['period' => 'range', 'start' => '2026-11-03', 'end' => '2026-11-04']);

    // Two Denver days, 30m and 10m: average 20m. Counted in Kolkata it would be one day with 30m.
    expect($payload['companyAverageSeconds'])->toBe(20 * 60);
});

test('a role nobody holds has no focus time', function (): void {
    $owner = User::factory()->withOrganization()->create();

    $payload = companyDashboardSlot($owner, 'focus', ['role' => DefaultOrganizationRoles::MANAGER]);

    expect($payload)->toBe(['companyAverageSeconds' => null, 'change' => null, 'byTeam' => []]);
});
