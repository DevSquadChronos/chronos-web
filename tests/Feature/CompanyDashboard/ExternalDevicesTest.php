<?php

declare(strict_types = 1);

use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

test('counts USB connections in the period for the selected team only', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    $organization->run(function () use ($developer, $manager): void {
        UsbDeviceEvent::factory()->by($developer)->create(['occurred_at' => '2026-11-03 10:00:00']);
        UsbDeviceEvent::factory()->by($developer)->create(['occurred_at' => '2026-11-04 10:00:00']);
        UsbDeviceEvent::factory()->by($developer)->removed()->create(['occurred_at' => '2026-11-04 11:00:00']);
        UsbDeviceEvent::factory()->by($developer)->create(['occurred_at' => '2026-10-20 10:00:00']);
        UsbDeviceEvent::factory()->by($manager)->create(['occurred_at' => '2026-11-03 10:00:00']);
    });

    expect(companyDashboardSlot($owner, 'risk')['externalDevices']['count'])->toBe(3)
        ->and(companyDashboardSlot($owner, 'risk', ['role' => DefaultOrganizationRoles::MEMBER])['externalDevices']['count'])->toBe(2);
});
