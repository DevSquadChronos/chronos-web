<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

test('tracked time splits into project work and idle that add up to 100', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $start        = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    userDashboardEntry($organization, $member, $start, 3600);
    activitySamples($organization, $member, $start, 6, active: false);

    $payload = companyDashboardSlot($owner, 'timeAllocation');

    expect($payload['trackedSeconds'])->toBe(3600)
        ->and($payload['categories'])->toBe([
            ['key' => 'project', 'seconds' => 3240, 'sharePercent' => 90],
            ['key' => 'idle', 'seconds' => 360, 'sharePercent' => 10],
        ])
        ->and($payload['insight'])->toBeNull();
});

test('names the team holding most idle time when idle is above 10%', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $developer    = activeMemberOf($organization);
    $start        = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    userDashboardEntry($organization, $manager, $start, 3600);
    userDashboardEntry($organization, $developer, $start, 3600);
    activitySamples($organization, $manager, $start, 20, active: false);
    activitySamples($organization, $developer, $start, 2, active: false);

    $payload = companyDashboardSlot($owner, 'timeAllocation');

    expect($payload['insight'])->toBe(['sharePercent' => 18.3, 'team' => 'Product Manager']);
});

test('no tracked time gives empty shares', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect(companyDashboardSlot($owner, 'timeAllocation')['categories'][0]['sharePercent'])->toBe(0);
});

test('no team is named when idle time is split evenly', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $start        = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $role) {
        $person = activeMemberOf($organization, $role);
        userDashboardEntry($organization, $person, $start, 3600);
        activitySamples($organization, $person, $start, 12, active: false);
    }

    $payload = companyDashboardSlot($owner, 'timeAllocation');

    expect($payload['categories'][1])->toBe(['key' => 'idle', 'seconds' => 1440, 'sharePercent' => 20])
        ->and($payload['insight'])->toBeNull();
});
