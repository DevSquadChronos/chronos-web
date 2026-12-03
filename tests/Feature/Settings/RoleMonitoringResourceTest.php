<?php

declare(strict_types = 1);

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Http\Resources\RoleMonitoringResource;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

test('a role without overrides exposes the defaults with every override empty', function (): void {
    $organization = Organization::factory()->create();

    [$role, $payload] = $organization->run(function (): array {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        return [$role, new RoleMonitoringResource($role)->resolve(request())];
    });

    $defaults = ['screenshotCapture' => true, 'blurScreenshots' => false, 'screenshotInterval' => 10, 'idleReminder' => 5, 'usbMonitoring' => true, 'gitRemoteMonitoring' => true];

    expect($payload)->toBe([
        'id'        => $role->id,
        'name'      => 'Developer',
        'effective' => $defaults,
        'overrides' => ['screenshotCapture' => null, 'blurScreenshots' => null, 'screenshotInterval' => null, 'idleReminder' => null, 'usbMonitoring' => null, 'gitRemoteMonitoring' => null],
        'inherited' => $defaults,
    ]);
});

test('a role override shows in its effective values and overrides while inherited keeps the organization values', function (): void {
    $organization = Organization::factory()->create();

    [$role, $payload] = $organization->run(function (): array {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForOrganization([
            'screenshot_capture'             => true,
            'blur_screenshots'               => false,
            'screenshot_interval_minutes'    => ScreenshotInterval::FiveMinutes,
            'idle_reminder_minutes'          => IdleReminder::ThreeMinutes,
            'usb_monitoring'                 => true,
            'git_remote_monitoring'          => false,
            'members_can_delete_screenshots' => true,
        ]);
        MonitoringSetting::storeForRole($role, [
            ...MonitoringSetting::clearedValues(),
            'blur_screenshots'            => true,
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes,
        ]);

        return [$role, new RoleMonitoringResource($role)->resolve(request())];
    });

    expect($payload)->toBe([
        'id'        => $role->id,
        'name'      => 'Developer',
        'effective' => ['screenshotCapture' => true, 'blurScreenshots' => true, 'screenshotInterval' => 15, 'idleReminder' => 3, 'usbMonitoring' => true, 'gitRemoteMonitoring' => false],
        'overrides' => ['screenshotCapture' => null, 'blurScreenshots' => true, 'screenshotInterval' => 15, 'idleReminder' => null, 'usbMonitoring' => null, 'gitRemoteMonitoring' => null],
        'inherited' => ['screenshotCapture' => true, 'blurScreenshots' => false, 'screenshotInterval' => 5, 'idleReminder' => 3, 'usbMonitoring' => true, 'gitRemoteMonitoring' => false],
    ]);
});
