<?php

declare(strict_types = 1);

use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use App\Models\User;

function usbVolumeFilesUrl(Organization | string $organization, string $clientEventId): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/usb-device-events/{$clientEventId}/files";
}

function connectedUsbEventFor(Organization $organization, User $member): UsbDeviceEvent
{
    return $organization->run(fn(): UsbDeviceEvent => UsbDeviceEvent::factory()->by($member)->withFileSnapshot(3)->create());
}

/** @return array<int, array<string, mixed>> */
function usbVolumeFileEntries(): array
{
    return [
        ['parent_path' => '/', 'name' => 'Projects', 'is_directory' => true, 'size_bytes' => null],
        ['parent_path' => '/Projects', 'name' => 'contract.pdf', 'is_directory' => false, 'size_bytes' => 482_133],
        ['parent_path' => '/Projects', 'name' => 'budget.xlsx', 'is_directory' => false, 'size_bytes' => 10_240],
    ];
}

/**
 * Fills an event's snapshot with generated entries without going through the API.
 */
function fillUsbVolumeFiles(Organization $organization, UsbDeviceEvent $event, int $count): void
{
    $organization->run(function () use ($event, $count): void {
        collect(range(1, $count))
            ->map(fn(int $index) => [
                'usb_device_event_id' => $event->id,
                'parent_path'         => '/bulk',
                'name'                => "file-{$index}.txt",
                'is_directory'        => false,
                'size_bytes'          => 1,
                'path_hash'           => UsbVolumeFile::pathHash('/bulk', "file-{$index}.txt"),
            ])
            ->chunk(1_000)
            ->each(fn($rows) => UsbVolumeFile::query()->insert($rows->values()->all()));
    });
}

test('a chunk of entries is stored for the member connected event', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => usbVolumeFileEntries()],
    );

    $response->assertCreated();
    $response->assertExactJson(['received' => 3]);

    $organization->run(function () use ($event): void {
        $files = UsbVolumeFile::query()->where('usb_device_event_id', $event->id)->orderBy('id')->get();

        expect($files)->toHaveCount(3)
            ->and($files[0]->parent_path)->toBe('/')
            ->and($files[0]->name)->toBe('Projects')
            ->and($files[0]->is_directory)->toBeTrue()
            ->and($files[0]->size_bytes)->toBeNull()
            ->and($files[1]->size_bytes)->toBe(482_133)
            ->and($files[1]->path_hash)->toBe(UsbVolumeFile::pathHash('/Projects', 'contract.pdf'));
    });
});

test('a re-sent chunk does not duplicate entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);
    $url          = usbVolumeFilesUrl($organization, $event->client_event_id);

    $this->withHeaders(tokenHeaderFor($member))->postJson($url, ['files' => usbVolumeFileEntries()])->assertCreated();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson($url, ['files' => usbVolumeFileEntries()]);

    $response->assertCreated();
    $response->assertExactJson(['received' => 3]);
});

test('duplicate entries inside one chunk are stored once', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);
    $entry        = usbVolumeFileEntries()[1];

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => [$entry, $entry]],
    )->assertCreated()->assertExactJson(['received' => 1]);
});

test('an unknown client event id is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, 'f5f1b6b4-0000-4000-8000-000000000000'),
        ['files' => usbVolumeFileEntries()],
    )->assertNotFound();
});

test('an event of another member is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $owner        = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $owner);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => usbVolumeFileEntries()],
    )->assertNotFound();

    $organization->run(fn() => expect(UsbVolumeFile::query()->count())->toBe(0));
});

test('entries for a removed event are rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = $organization->run(fn(): UsbDeviceEvent => UsbDeviceEvent::factory()->by($member)->removed()->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => usbVolumeFileEntries()],
    )->assertUnprocessable();
});

test('entries beyond the snapshot cap are rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);

    fillUsbVolumeFiles($organization, $event, UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES - 1);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => usbVolumeFileEntries()],
    )->assertUnprocessable();

    $organization->run(fn() => expect(UsbVolumeFile::query()->count())->toBe(UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES - 1));
});

test('re-sending stored entries at the cap is still accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);

    fillUsbVolumeFiles($organization, $event, UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => [['parent_path' => '/bulk', 'name' => 'file-1.txt', 'is_directory' => false, 'size_bytes' => 1]]],
    )->assertCreated()->assertExactJson(['received' => UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES]);
});

test('an invalid chunk is rejected', function (Closure $files): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => $files()],
    )->assertUnprocessable();
})->with([
    'no entries'            => [fn() => []],
    'more than 500 entries' => [fn() => array_map(
        fn(int $index) => ['parent_path' => '/', 'name' => "f{$index}", 'is_directory' => false, 'size_bytes' => 1],
        range(1, 501),
    )],
    'missing name'                => [fn() => [['parent_path' => '/', 'is_directory' => false, 'size_bytes' => 1]]],
    'relative parent path'        => [fn() => [['parent_path' => 'Projects', 'name' => 'a', 'is_directory' => false, 'size_bytes' => 1]]],
    'name too long'               => [fn() => [['parent_path' => '/', 'name' => str_repeat('a', 256), 'is_directory' => false, 'size_bytes' => 1]]],
    'parent path too long'        => [fn() => [['parent_path' => '/' . str_repeat('a', 4096), 'name' => 'a', 'is_directory' => false, 'size_bytes' => 1]]],
    'negative size'               => [fn() => [['parent_path' => '/', 'name' => 'a', 'is_directory' => false, 'size_bytes' => -1]]],
    'is directory is not boolean' => [fn() => [['parent_path' => '/', 'name' => 'a', 'is_directory' => 'yes', 'size_bytes' => 1]]],
]);

test('entries are refused when usb monitoring is disabled', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['usb_monitoring' => false]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        usbVolumeFilesUrl($organization, $event->client_event_id),
        ['files' => usbVolumeFileEntries()],
    )->assertForbidden();
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $event        = connectedUsbEventFor($organization, $member);

    $this->postJson(usbVolumeFilesUrl($organization, $event->client_event_id), ['files' => usbVolumeFileEntries()])
        ->assertUnauthorized();
});

test('a member of another organization is refused', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($outsider))->postJson(
        usbVolumeFilesUrl($organization, 'f5f1b6b4-0000-4000-8000-000000000000'),
        ['files' => usbVolumeFileEntries()],
    )->assertForbidden();
});
