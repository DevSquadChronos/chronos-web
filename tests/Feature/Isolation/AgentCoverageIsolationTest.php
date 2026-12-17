<?php

declare(strict_types = 1);

use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

test('the same computer checking in to two organizations is two separate devices', function (): void {
    $organizationA = Organization::factory()->create();
    $organizationB = Organization::factory()->create();
    $member        = activeMemberOf($organizationA);
    $organizationB->users()->attach($member, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $payload = ['identifier' => '8f0c3a5e-2b1d-4c7a-9e55-0d3b6f1a2c44', 'computer_name' => 'Shared.local'];

    $this->withHeaders(tokenHeaderFor($member))->putJson("/api/organizations/{$organizationA->slug}/device", $payload)->assertNoContent();
    $this->withHeaders(tokenHeaderFor($member))->putJson("/api/organizations/{$organizationB->slug}/device", $payload)->assertNoContent();

    $organizationA->run(function () use ($organizationA): void {
        expect(Device::query()->sole()->organization_id)->toBe($organizationA->id)
            ->and(DeviceCheckIn::query()->sole()->organization_id)->toBe($organizationA->id);
    });

    $organizationB->run(function () use ($organizationB): void {
        expect(Device::query()->sole()->organization_id)->toBe($organizationB->id)
            ->and(DeviceCheckIn::query()->sole()->organization_id)->toBe($organizationB->id);
    });
});

test('the not-reporting list of another organization is not found', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();

    actingAs($ownerA)
        ->getJson(route('dashboard.company.agent-coverage.devices', ['organization' => $ownerB->currentOrganization->slug]))
        ->assertNotFound();
});

test('the not-reporting list only shows devices of the current organization, even for a person in both', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
    $ownerA        = User::factory()->withOrganization()->create();
    $ownerB        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = $ownerB->currentOrganization;
    $shared        = activeMemberOf($organizationA);
    $organizationB->users()->attach($shared, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $deviceInA = $organizationA->run(fn() => DeviceCheckIn::factory()->for(Device::factory()->forMember($shared))->at(CarbonImmutable::parse('2026-11-02 10:00:00'))->create()->device_id);
    $organizationB->run(fn() => DeviceCheckIn::factory()->for(Device::factory()->forMember($shared))->at(CarbonImmutable::parse('2026-11-03 10:00:00'))->create());

    actingAs($ownerA)
        ->getJson(route('dashboard.company.agent-coverage.devices', ['organization' => $organizationA->slug, 'period' => 'range', 'start' => '2026-11-10', 'end' => '2026-11-16']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $deviceInA);
});
