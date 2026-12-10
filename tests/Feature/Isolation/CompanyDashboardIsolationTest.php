<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

function seedCompanyDashboardOrganization(Organization $organization, User $shared, int $hours, int $idleMinutes, int $usbEvents): void
{
    $start = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    userDashboardEntry($organization, $shared, $start, $hours * 3600);
    activitySamples($organization, $shared, $start, $idleMinutes, active: false);
    activitySamples($organization, $shared, $start->addHours(2), 30);

    $organization->run(function () use ($shared, $usbEvents): void {
        UsbDeviceEvent::factory()->count($usbEvents)->by($shared)->create(['occurred_at' => '2026-11-03 10:00:00']);
    });
}

test('the company dashboard only measures the current organization, even for a person in both', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;
    $shared = activeMemberOf($a);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    seedCompanyDashboardOrganization($a, $shared, hours: 2, idleMinutes: 12, usbEvents: 1);
    seedCompanyDashboardOrganization($b, $shared, hours: 5, idleMinutes: 30, usbEvents: 4);

    expect(companyDashboardSlot($ownerA, 'kpis')['trackedSeconds'])->toBe(2 * 3600)
        ->and(companyDashboardSlot($ownerA, 'kpis')['idlePercent'])->toBe(10)
        ->and(companyDashboardSlot($ownerA, 'timeByProject')['totalProjects'])->toBe(1)
        ->and(companyDashboardSlot($ownerA, 'risk')['externalDevices']['count'])->toBe(1)
        ->and(companyDashboardSlot($ownerA, 'focus')['companyAverageSeconds'])->toBe(30 * 60)
        ->and(companyDashboardSlot($ownerB, 'kpis')['trackedSeconds'])->toBe(5 * 3600)
        ->and(companyDashboardSlot($ownerB, 'risk')['externalDevices']['count'])->toBe(4);
});

test('a workspace admin only sees their own organization on the company and team dashboards', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;
    $admin  = activeMemberOf($a, DefaultOrganizationRoles::ADMIN);
    $admin->update(['current_organization_id' => $a->id]);
    $b->users()->attach($admin, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $shared = activeMemberOf($a);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    seedCompanyDashboardOrganization($a, $shared, hours: 2, idleMinutes: 12, usbEvents: 1);
    seedCompanyDashboardOrganization($b, $shared, hours: 5, idleMinutes: 30, usbEvents: 4);

    expect(companyDashboardSlot($admin, 'kpis')['trackedSeconds'])->toBe(2 * 3600);

    actingAs($admin)->get(companyDashboardUrl($b))->assertRedirect(userDashboardUrl($b));
    actingAs($admin)->get(teamDashboardUrl($b))->assertRedirect(userDashboardUrl($b));
});

test('the security items only list the current organization, even for a person in both', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;
    $shared = activeMemberOf($a);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    foreach ([[$a, 'DRIVE A', 'command in a'], [$b, 'DRIVE B', 'command in b']] as [$organization, $volume, $command]) {
        $organization->run(function () use ($shared, $volume, $command): void {
            $clientEventId = fake()->uuid();
            UsbDeviceEvent::factory()->by($shared)->create(['client_event_id' => $clientEventId, 'volume_name' => $volume]);

            $device = SuspiciousActivityEvent::factory()->by($shared)->externalDevice()->at(CarbonImmutable::parse('2026-11-03 10:00:00'))->create();
            SuspiciousActivityOccurrence::factory()->create(['suspicious_activity_event_id' => $device, 'client_event_id' => $clientEventId]);

            $commandEvent = SuspiciousActivityEvent::factory()->by($shared)->suspiciousCommand()->at(CarbonImmutable::parse('2026-11-04 10:00:00'))->create();
            SuspiciousActivityOccurrence::factory()->create(['suspicious_activity_event_id' => $commandEvent, 'details' => ['command' => $command]]);
        });
    }

    $details = fn(User $owner) => collect(companyDashboardSlot($owner, 'securityItems')['data'])->pluck('details')->all();

    expect($details($ownerA))->toBe([['command' => 'command in a'], ['deviceName' => 'DRIVE A', 'deviceType' => 'USB storage']])
        ->and($details($ownerB))->toBe([['command' => 'command in b'], ['deviceName' => 'DRIVE B', 'deviceType' => 'USB storage']]);
});

test('high manual time alerts only use the current organization, even for a person in both', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;
    $shared = activeMemberOf($a);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    foreach ([[$a, 3], [$b, 1]] as [$organization, $manualHours]) {
        $project = $organization->run(fn() => Project::factory()->create());
        manualTimeEntry($organization, $shared, $project, 3 * 3600, '2026-11-03 09:00:00');
        manualTimeAdded($organization, $shared, $project, $manualHours * 3600, '2026-11-03 18:00:00');
    }

    expect(companyDashboardSlot($ownerA, 'needsAttention')['highManualTime']['people'][0]['share'])->toEqual(50.0)
        ->and(companyDashboardSlot($ownerB, 'needsAttention')['highManualTime']['people'][0]['share'])->toEqual(25.0);
});
