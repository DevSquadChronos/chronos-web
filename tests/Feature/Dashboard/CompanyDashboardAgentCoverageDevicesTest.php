<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

/** @param array<string, mixed> $query */
function agentCoverageDevicesUrl(string $slug, array $query = []): string
{
    return route('dashboard.company.agent-coverage.devices', [
        'organization' => $slug,
        'period'       => 'range',
        'start'        => '2026-11-10',
        'end'          => '2026-11-16',
        ...$query,
    ]);
}

/**
 * @param list<string> $seenAt
 * @param array<string, mixed> $attributes
 */
function coverageDevice(Organization $organization, User $member, array $seenAt, array $attributes = []): Device
{
    return $organization->run(function () use ($member, $seenAt, $attributes): Device {
        $device = Device::factory()->forMember($member)->create($attributes);

        foreach ($seenAt as $moment) {
            DeviceCheckIn::factory()->for($device)->at(CarbonImmutable::parse($moment, 'UTC'))->create();
        }

        return $device;
    });
}

test('lists the devices that did not report in the period with person, computer name and last seen', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $member->update(['name' => 'Ana Silent']);

    $silent = coverageDevice($organization, $member, ['2026-11-01 08:00:00', '2026-11-03 15:00:00'], ['computer_name' => 'Anas-MacBook-Pro.local']);
    coverageDevice($organization, activeMemberOf($organization), ['2026-11-12 09:00:00']);

    actingAs($owner)->getJson(agentCoverageDevicesUrl($organization->slug))
        ->assertOk()
        ->assertExactJson([
            'label' => 'computers that did not report',
            'users' => [[
                'id'        => $silent->id,
                'name'      => 'Ana Silent',
                'avatarUrl' => $member->avatar,
                'value'     => '2026-11-03T15:00:00+00:00',
                'detail'    => 'Anas-MacBook-Pro.local',
            ]],
        ]);
});

test('last seen is the latest check-in before the period ends', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    coverageDevice($organization, activeMemberOf($organization), ['2026-11-05 10:00:00', '2026-11-18 10:00:00']);

    actingAs($owner)->getJson(agentCoverageDevicesUrl($organization->slug))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.value', '2026-11-05T10:00:00+00:00');
});

test('lists the device silent the longest first, then by name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $zoe          = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe Zephyr']);
    $amy = activeMemberOf($organization);
    $amy->update(['name' => 'Amy Adams']);
    $bob = activeMemberOf($organization);
    $bob->update(['name' => 'Bob Brown']);

    coverageDevice($organization, $zoe, ['2026-11-02 10:00:00']);
    coverageDevice($organization, $amy, ['2026-11-02 10:00:00']);
    coverageDevice($organization, $bob, ['2026-10-25 10:00:00']);

    $response = actingAs($owner)->getJson(agentCoverageDevicesUrl($organization->slug))->assertOk();

    expect($response->json('users.*.name'))->toBe(['Bob Brown', 'Amy Adams', 'Zoe Zephyr']);
});

test('a member with two silent computers is listed twice', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    coverageDevice($organization, $member, ['2026-11-02 10:00:00'], ['computer_name' => null]);
    coverageDevice($organization, $member, ['2026-11-03 10:00:00']);

    actingAs($owner)->getJson(agentCoverageDevicesUrl($organization->slug))
        ->assertOk()
        ->assertJsonCount(2, 'users')
        ->assertJsonPath('users.0.detail', 'Unknown computer');
});

test('the role filter limits the devices listed', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    $developerDevice = coverageDevice($organization, $developer, ['2026-11-02 10:00:00']);
    coverageDevice($organization, $manager, ['2026-11-02 10:00:00']);

    actingAs($owner)->getJson(agentCoverageDevicesUrl($organization->slug, ['role' => DefaultOrganizationRoles::MEMBER]))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $developerDevice->id);
});

test('returns an empty list when every device reported', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    coverageDevice($organization, activeMemberOf($organization), ['2026-11-12 09:00:00']);

    actingAs($owner)->getJson(agentCoverageDevicesUrl($organization->slug))
        ->assertOk()
        ->assertExactJson(['label' => 'computers that did not report', 'users' => []]);
});

test('denies a member without company insights', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs(activeMemberOf($organization))
        ->getJson(agentCoverageDevicesUrl($organization->slug))
        ->assertRedirect();
});

test('refuses a viewer without view security events', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, false);

    actingAs($manager)
        ->getJson(agentCoverageDevicesUrl($organization->slug))
        ->assertForbidden();
});
