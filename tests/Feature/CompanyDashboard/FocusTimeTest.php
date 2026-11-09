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
    activitySamples($organization, $member, CarbonImmutable::parse('2026-10-28 09:00', 'UTC'), 30);

    expect(companyDashboardSlot($owner, 'focus')['change'])->toBe(['value' => 10, 'direction' => 'up']);
});

test('no activity means no focus figure', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect(companyDashboardSlot($owner, 'focus')['companyAverageSeconds'])->toBeNull();
});
