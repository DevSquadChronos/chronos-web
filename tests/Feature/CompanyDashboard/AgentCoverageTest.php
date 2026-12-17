<?php

declare(strict_types = 1);

use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

/** @return array{period: string, start: string, end: string} */
function coverageWeek(): array
{
    return ['period' => 'range', 'start' => '2026-11-10', 'end' => '2026-11-16'];
}

/** @param list<string> $seenAt */
function deviceSeenAt(Organization $organization, User $member, array $seenAt): Device
{
    return $organization->run(function () use ($member, $seenAt): Device {
        $device = Device::factory()->forMember($member)->create();

        foreach ($seenAt as $moment) {
            DeviceCheckIn::factory()->for($device)->at(CarbonImmutable::parse($moment, 'UTC'))->create();
        }

        return $device;
    });
}

test('coverage is the share of devices in scope that reported in the period', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($organization, $member): void {
        $devices = Device::factory()->count(100)->forMember($member)->create();

        DeviceCheckIn::query()->insert($devices->take(96)->map(fn(Device $device) => [
            'organization_id' => $organization->id,
            'device_id'       => $device->id,
            'seen_at'         => '2026-11-12 09:00:00',
        ])->all());

        DeviceCheckIn::query()->insert($devices->skip(96)->map(fn(Device $device) => [
            'organization_id' => $organization->id,
            'device_id'       => $device->id,
            'seen_at'         => '2026-11-02 09:00:00',
        ])->values()->all());
    });

    expect(companyDashboardSlot($owner, 'risk', coverageWeek())['agentCoverage'])->toBe(['reporting' => 96, 'total' => 100]);
});

test('a device silent for up to 30 days before the period still counts as not reporting', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    deviceSeenAt($organization, $member, ['2026-11-12 09:00:00']);
    deviceSeenAt($organization, $member, ['2026-10-31 09:00:00']);
    deviceSeenAt($organization, $member, ['2026-10-11 09:00:00']);
    deviceSeenAt($organization, $member, ['2026-10-01 09:00:00']);

    expect(companyDashboardSlot($owner, 'risk', coverageWeek())['agentCoverage'])->toBe(['reporting' => 1, 'total' => 3]);
});

test('a device first seen after the period does not count in it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    deviceSeenAt($organization, $member, ['2026-11-12 09:00:00']);
    deviceSeenAt($organization, $member, ['2026-11-18 09:00:00']);

    expect(companyDashboardSlot($owner, 'risk', coverageWeek())['agentCoverage'])->toBe(['reporting' => 1, 'total' => 1]);
});

test('the period boundaries are inclusive of the start and exclusive of the end', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    deviceSeenAt($organization, $member, ['2026-11-10 00:00:00']);
    deviceSeenAt($organization, $member, ['2026-11-09 23:00:00']);
    deviceSeenAt($organization, $member, ['2026-11-17 00:00:00']);

    expect(companyDashboardSlot($owner, 'risk', coverageWeek())['agentCoverage'])->toBe(['reporting' => 1, 'total' => 2]);
});

test('the role filter limits the devices counted', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    deviceSeenAt($organization, $developer, ['2026-11-12 09:00:00']);
    deviceSeenAt($organization, $manager, ['2026-11-01 09:00:00']);

    expect(companyDashboardSlot($owner, 'risk', coverageWeek())['agentCoverage'])->toBe(['reporting' => 1, 'total' => 2])
        ->and(companyDashboardSlot($owner, 'risk', [...coverageWeek(), 'role' => DefaultOrganizationRoles::MEMBER])['agentCoverage'])->toBe(['reporting' => 1, 'total' => 1])
        ->and(companyDashboardSlot($owner, 'risk', [...coverageWeek(), 'role' => DefaultOrganizationRoles::MANAGER])['agentCoverage'])->toBe(['reporting' => 0, 'total' => 1]);
});

test('devices of deactivated and former members do not count', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $deactivated  = activeMemberOf($organization);
    $former       = activeMemberOf($organization);

    deviceSeenAt($organization, $deactivated, ['2026-11-01 09:00:00']);
    deviceSeenAt($organization, $former, ['2026-11-12 09:00:00']);
    $organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);
    $organization->users()->detach($former);

    expect(companyDashboardSlot($owner, 'risk', coverageWeek())['agentCoverage'])->toBe(['reporting' => 0, 'total' => 0]);
});

test('an organization without devices reports zero of zero', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect(companyDashboardSlot($owner, 'risk')['agentCoverage'])->toBe(['reporting' => 0, 'total' => 0]);
});

test('coverage is measured with a single query', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Collection::times(3, function () use ($organization): void {
        deviceSeenAt($organization, activeMemberOf($organization), ['2026-11-12 09:00:00']);
    });

    $queries = capturedQueries(fn() => companyDashboardSlot($owner, 'risk', coverageWeek()));

    expect(queriesTouching($queries, 'device_check_ins'))->toBe(1);
});

test('check-ins near the edges of a half-hour-offset viewer\'s day land on the right side', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'Asia/Kolkata']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    // Today in Kolkata runs from 2026-11-19 18:30 to 2026-11-20 18:30 UTC.
    deviceSeenAt($organization, $member, ['2026-11-19 18:40:00']);
    deviceSeenAt($organization, $member, ['2026-11-19 18:20:00']);
    deviceSeenAt($organization, $member, ['2026-11-20 18:40:00']);

    expect(companyDashboardSlot($owner, 'risk', ['period' => 'today'])['agentCoverage'])->toBe(['reporting' => 1, 'total' => 2]);
});
