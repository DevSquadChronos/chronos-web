<?php

declare(strict_types = 1);

use App\Enums\SecurityEventSeverity;
use App\Enums\SuspiciousActivityPattern;
use App\Enums\UsbDeviceAction;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\UsbDeviceEvent;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Str;

function usbDeviceEventsUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/usb-device-events";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function usbDeviceEventPayload(array $overrides = []): array
{
    return [
        'client_event_id'         => Str::uuid()->toString(),
        'action'                  => 'connected',
        'device_identifier'       => 'disk4s1',
        'volume_name'             => 'KINGSTON',
        'volume_uuid'             => '6F1C2D3E-4A5B-4C6D-8E9F-0A1B2C3D4E5F',
        'vendor'                  => 'Kingston',
        'model'                   => 'DataTraveler 3.0',
        'vendor_id'               => 2385,
        'product_id'              => 5718,
        'capacity_bytes'          => 31_457_280_000,
        'filesystem'              => 'exfat',
        'file_snapshot_total'     => 1234,
        'file_snapshot_truncated' => false,
        'occurred_at'             => '2026-10-05T14:03:12-03:00',
        ...$overrides,
    ];
}

test('a connected event is stored for the member and organization', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = usbDeviceEventPayload();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), $payload);

    $response->assertCreated();
    $response->assertExactJson([
        'event' => [
            'clientEventId' => $payload['client_event_id'],
            'action'        => 'connected',
            'occurredAt'    => '2026-10-05T17:03:12+00:00',
        ],
    ]);

    $organization->run(function () use ($member, $organization, $payload): void {
        $event = UsbDeviceEvent::query()->sole();

        expect($event->organization_id)->toBe($organization->id)
            ->and($event->user_id)->toBe($member->id)
            ->and($event->client_event_id)->toBe($payload['client_event_id'])
            ->and($event->action)->toBe(UsbDeviceAction::Connected)
            ->and($event->device_identifier)->toBe('disk4s1')
            ->and($event->volume_name)->toBe('KINGSTON')
            ->and($event->volume_uuid)->toBe('6F1C2D3E-4A5B-4C6D-8E9F-0A1B2C3D4E5F')
            ->and($event->vendor)->toBe('Kingston')
            ->and($event->model)->toBe('DataTraveler 3.0')
            ->and($event->vendor_id)->toBe(2385)
            ->and($event->product_id)->toBe(5718)
            ->and($event->capacity_bytes)->toBe(31_457_280_000)
            ->and($event->filesystem)->toBe('exfat')
            ->and($event->file_snapshot_total)->toBe(1234)
            ->and($event->file_snapshot_truncated)->toBeFalse()
            ->and($event->occurred_at->utc()->toIso8601String())->toBe('2026-10-05T17:03:12+00:00');
    });
});

test('a removed event is stored', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['action' => 'removed', 'file_snapshot_total' => null, 'file_snapshot_truncated' => null]),
    );

    $response->assertCreated();

    $organization->run(fn() => expect(UsbDeviceEvent::query()->sole()->action)->toBe(UsbDeviceAction::Removed));
});

test('a removed event cannot carry a file snapshot', function (array $snapshot): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['action' => 'removed', 'file_snapshot_total' => null, 'file_snapshot_truncated' => null, ...$snapshot]),
    );

    $response->assertUnprocessable();
})->with([
    'total'     => [['file_snapshot_total' => 10]],
    'truncated' => [['file_snapshot_truncated' => true]],
]);

test('a replayed event is accepted once and keeps the stored values', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = usbDeviceEventPayload();

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), $payload)->assertCreated();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        [...$payload, 'volume_name' => 'RENAMED'],
    );

    $response->assertOk();
    $response->assertJsonPath('event.clientEventId', $payload['client_event_id']);

    $organization->run(fn() => expect(UsbDeviceEvent::query()->sole()->volume_name)->toBe('KINGSTON'));
});

test('two members may report the same client event id', function (): void {
    $organization = Organization::factory()->create();
    $first        = activeMemberOf($organization);
    $second       = activeMemberOf($organization);
    $payload      = usbDeviceEventPayload();

    $this->withHeaders(tokenHeaderFor($first))->postJson(usbDeviceEventsUrl($organization), $payload)->assertCreated();
    $this->withHeaders(tokenHeaderFor($second))->postJson(usbDeviceEventsUrl($organization), $payload)->assertCreated();

    $organization->run(fn() => expect(UsbDeviceEvent::query()->count())->toBe(2));
});

test('optional device details may be omitted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), [
        'client_event_id'   => Str::uuid()->toString(),
        'action'            => 'connected',
        'device_identifier' => 'disk5s1',
        'occurred_at'       => '2026-10-05T14:03:12-03:00',
    ]);

    $response->assertCreated();

    $organization->run(function (): void {
        $event = UsbDeviceEvent::query()->sole();

        expect($event->volume_name)->toBeNull()
            ->and($event->vendor_id)->toBeNull()
            ->and($event->capacity_bytes)->toBeNull()
            ->and($event->file_snapshot_total)->toBeNull()
            ->and($event->file_snapshot_truncated)->toBeFalse();
    });
});

test('an event delivered late keeps the time it happened', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['occurred_at' => '2026-09-01T08:00:00+02:00']),
    )->assertCreated();

    $organization->run(fn() => expect(UsbDeviceEvent::query()->sole()->occurred_at->utc()->toIso8601String())->toBe('2026-09-01T06:00:00+00:00'));
});

test('an invalid event is rejected', function (array $overrides): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload($overrides),
    );

    $response->assertUnprocessable();

    $organization->run(fn() => expect(UsbDeviceEvent::query()->count())->toBe(0));
})->with([
    'missing client event id'     => [['client_event_id' => null]],
    'client event id is not uuid' => [['client_event_id' => 'abc']],
    'unknown action'              => [['action' => 'plugged']],
    'missing device identifier'   => [['device_identifier' => null]],
    'device identifier too long'  => [['device_identifier' => str_repeat('a', 256)]],
    'volume name too long'        => [['volume_name' => str_repeat('a', 256)]],
    'vendor too long'             => [['vendor' => str_repeat('a', 256)]],
    'model too long'              => [['model' => str_repeat('a', 256)]],
    'filesystem too long'         => [['filesystem' => str_repeat('a', 51)]],
    'negative capacity'           => [['capacity_bytes' => -1]],
    'vendor id out of range'      => [['vendor_id' => 65536]],
    'product id out of range'     => [['product_id' => -1]],
    'snapshot total over the cap' => [['file_snapshot_total' => 10_001]],
    'snapshot truncated not bool' => [['file_snapshot_truncated' => 'maybe']],
    'missing occurred at'         => [['occurred_at' => null]],
    'malformed occurred at'       => [['occurred_at' => '05/10/2026 14:03']],
]);

test('organization and user ids in the body are ignored', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $someoneElse  = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['organization_id' => $other->id, 'user_id' => $someoneElse->id]),
    )->assertCreated();

    $organization->run(function () use ($organization, $member): void {
        $event = UsbDeviceEvent::query()->sole();

        expect($event->organization_id)->toBe($organization->id)
            ->and($event->user_id)->toBe($member->id);
    });
});

test('an event is refused when the organization disabled usb monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['usb_monitoring' => false]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())
        ->assertForbidden();

    $organization->run(fn() => expect(UsbDeviceEvent::query()->count())->toBe(0));
});

test('an event is refused when the member override disables usb monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['usb_monitoring' => true]);
        MonitoringSetting::storeForUser($member, ['usb_monitoring' => false]);
    });

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())
        ->assertForbidden();
});

test('a member override enabling usb monitoring wins over a disabled role', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member): void {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, ['usb_monitoring' => false]);
        MonitoringSetting::storeForUser($member, ['usb_monitoring' => true]);
    });

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())
        ->assertCreated();
});

test('a member of another organization is refused', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($outsider))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())
        ->assertForbidden();

    $organization->run(fn() => expect(UsbDeviceEvent::query()->count())->toBe(0));
});

test('a deactivated member is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())
        ->assertForbidden();
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $this->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())->assertUnauthorized();
});

test('an unknown organization slug is refused', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl('not-a-real-slug'), usbDeviceEventPayload())
        ->assertNotFound();
});

test('a connected device is recorded as an external device suspicious activity event', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = usbDeviceEventPayload();

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), $payload)->assertCreated();

    $organization->run(function () use ($member, $payload): void {
        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->pattern)->toBe(SuspiciousActivityPattern::ExternalDevice)
            ->and($event->user_id)->toBe($member->id)
            ->and($event->started_at->utc()->toIso8601String())->toBe('2026-10-05T17:03:12+00:00')
            ->and($event->subject)->toBe('KINGSTON')
            ->and($event->severity)->toBe(SecurityEventSeverity::High)
            ->and(SuspiciousActivityOccurrence::query()->sole()->client_event_id)->toBe($payload['client_event_id']);
    });
});

test('a connected device without a volume name is named by the next detail reported', function (array $overrides, string $subject): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload($overrides))->assertCreated();

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->sole()->subject)->toBe($subject));
})->with([
    'model'             => [['volume_name' => null], 'DataTraveler 3.0'],
    'vendor'            => [['volume_name' => null, 'model' => null], 'Kingston'],
    'device identifier' => [['volume_name' => null, 'model' => null, 'vendor' => null], 'disk4s1'],
]);

test('a removed device is not suspicious activity', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['action' => 'removed', 'file_snapshot_total' => null, 'file_snapshot_truncated' => null]),
    )->assertCreated();

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->count())->toBe(0));
});

test('a replayed connected device is one suspicious activity event', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = usbDeviceEventPayload();

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), $payload)->assertCreated();
    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), $payload)->assertOk();

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->sole()->occurrences)->toBe(1));
});

test('a refused device report records no suspicious activity', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['usb_monitoring' => false]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload())
        ->assertForbidden();

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->count())->toBe(0));
});

test('the computer a device was connected to is kept with its suspicious activity', function (array $overrides, ?string $expected): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(usbDeviceEventsUrl($organization), usbDeviceEventPayload($overrides))->assertCreated();

    $organization->run(fn() => expect(SuspiciousActivityOccurrence::query()->sole()->computer_name)->toBe($expected));
})->with([
    'reported'     => [['computer_name' => 'ROBERT-WIN-02'], 'ROBERT-WIN-02'],
    'not reported' => [[], null],
]);

test('a computer name over 255 characters is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['computer_name' => str_repeat('a', 256)]),
    )->assertUnprocessable()->assertJsonValidationErrors('computer_name');
});

test('a removed device report accepts a computer name without recording suspicious activity', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbDeviceEventsUrl($organization),
        usbDeviceEventPayload(['action' => 'removed', 'file_snapshot_total' => null, 'file_snapshot_truncated' => null, 'computer_name' => 'ROBERT-WIN-02']),
    )->assertCreated();

    $organization->run(fn() => expect(SuspiciousActivityOccurrence::query()->count())->toBe(0));
});
