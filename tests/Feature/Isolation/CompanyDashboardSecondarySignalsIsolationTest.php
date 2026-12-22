<?php

declare(strict_types = 1);

use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

test('an admin cannot read another organization manual-time users', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;

    actingAs($ownerA)
        ->getJson(route('dashboard.company.manual-time.users', ['organization' => $b->slug, 'period' => 'month']))
        ->assertNotFound();
});

test('an admin cannot read another organization external-device users', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;

    actingAs($ownerA)
        ->getJson(route('dashboard.company.external-devices.users', ['organization' => $b->slug, 'period' => 'month']))
        ->assertNotFound();
});

test('manual-time users only reflect the current organization, even for a person in both', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;

    $shared = activeMemberOf($a);
    $shared->update(['name' => 'Shared Member']);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $editorInB = activeMemberOf($b);
    $editorInB->update(['name' => 'B Editor']);

    // Shared has manual time only in A; a different person has it in B.
    addedByHand($a, userDashboardEntry($a, $shared, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 2 * 3600, ['manually_adjusted_at' => Carbon::parse('2026-11-18 09:05', 'UTC')]));
    addedByHand($b, userDashboardEntry($b, $editorInB, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 2 * 3600, ['manually_adjusted_at' => Carbon::parse('2026-11-18 09:05', 'UTC')]));

    actingAs($ownerB)
        ->getJson(route('dashboard.company.manual-time.users', ['organization' => $b->slug, 'period' => 'month']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $editorInB->id);
});

test('external-device users only reflect the current organization, even for a person in both', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;

    $shared = activeMemberOf($a);
    $shared->update(['name' => 'Shared Member']);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $deviceUserInB = activeMemberOf($b);
    $deviceUserInB->update(['name' => 'B Device User']);

    // Shared connected a device only in A; a different person did in B.
    $a->run(fn() => UsbDeviceEvent::factory()->by($shared)->create(['occurred_at' => '2026-11-18 10:00:00']));
    $b->run(fn() => UsbDeviceEvent::factory()->by($deviceUserInB)->create(['occurred_at' => '2026-11-18 10:00:00']));

    actingAs($ownerB)
        ->getJson(route('dashboard.company.external-devices.users', ['organization' => $b->slug, 'period' => 'month']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $deviceUserInB->id);
});

test('an admin cannot read another organization suspicious-activity users', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;

    actingAs($ownerA)
        ->getJson(route('dashboard.company.suspicious-activity.users', ['organization' => $b->slug, 'pattern' => 'suspicious_command', 'period' => 'month']))
        ->assertNotFound();
});

test('suspicious-activity users only reflect the current organization, even for a person in both', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;

    $shared = activeMemberOf($a);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $commanderInB = activeMemberOf($b);
    $at           = CarbonImmutable::parse('2026-11-18 10:00:00', 'UTC');

    // Shared ran a suspicious command only in A; a different person did in B.
    $a->run(fn() => SuspiciousActivityEvent::factory()->by($shared)->suspiciousCommand()->at($at)->create());
    $b->run(fn() => SuspiciousActivityEvent::factory()->by($commanderInB)->suspiciousCommand()->at($at)->create());

    actingAs($ownerB)
        ->getJson(route('dashboard.company.suspicious-activity.users', ['organization' => $b->slug, 'pattern' => 'suspicious_command', 'period' => 'month']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $commanderInB->id)
        ->assertJsonPath('users.0.value', '1 event');
});

test('artificial-activity users only reflect the current organization, even for a person in both', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;

    $shared = activeMemberOf($a);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $jigglerInB = activeMemberOf($b);
    $at         = CarbonImmutable::parse('2026-11-18 10:00:00', 'UTC');

    // Shared tracked time in both but only had artificial activity in A; a different person had it in B.
    foreach ([[$a, $shared], [$b, $shared], [$b, $jigglerInB]] as [$organization, $person]) {
        userDashboardEntry($organization, $person, $at->subHours(2), 10 * 3600);
    }

    foreach ([[$a, $shared, 7200], [$b, $jigglerInB, 1800]] as [$organization, $person, $seconds]) {
        $organization->run(function () use ($person, $at, $seconds): void {
            $event = SuspiciousActivityEvent::factory()->by($person)->artificialActivity()->at($at)->create();
            SuspiciousActivityOccurrence::factory()->create([
                'suspicious_activity_event_id' => $event->id,
                'occurred_at'                  => $at,
                'details'                      => ['signal' => 'pointer_jiggle', 'window_seconds' => (string) $seconds],
                'window_seconds'               => $seconds,
            ]);
        });
    }

    actingAs($ownerB)
        ->getJson(route('dashboard.company.suspicious-activity.users', ['organization' => $b->slug, 'pattern' => 'artificial_activity', 'period' => 'month']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $jigglerInB->id)
        ->assertJsonPath('users.0.value', '5% of tracked time');
});
