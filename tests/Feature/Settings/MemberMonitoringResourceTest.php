<?php

declare(strict_types = 1);

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Http\Resources\MemberMonitoringResource;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

test('a member without overrides exposes the defaults, all from the organization', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $payload = $organization->run(fn() => new MemberMonitoringResource(
        $member,
        Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail(),
    )->resolve(request()));

    $defaults = ['screenshotCapture' => true, 'blurScreenshots' => false, 'screenshotInterval' => 10, 'idleReminder' => 5, 'usbMonitoring' => true, 'gitRemoteMonitoring' => true];
    $layers   = ['screenshotCapture' => 'organization', 'blurScreenshots' => 'organization', 'screenshotInterval' => 'organization', 'idleReminder' => 'organization', 'usbMonitoring' => 'organization', 'gitRemoteMonitoring' => 'organization'];

    expect($payload)->toBe([
        'effective'     => $defaults,
        'overrides'     => ['screenshotCapture' => null, 'blurScreenshots' => null, 'screenshotInterval' => null, 'idleReminder' => null, 'usbMonitoring' => null, 'gitRemoteMonitoring' => null],
        'sources'       => $layers,
        'inheritedFrom' => $layers,
        'inherited'     => $defaults,
    ]);
});

test('a member override wins over the role and reports where every value comes from', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $payload = $organization->run(function () use ($member): array {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForOrganization([
            'screenshot_capture'             => true,
            'blur_screenshots'               => false,
            'screenshot_interval_minutes'    => ScreenshotInterval::FiveMinutes,
            'idle_reminder_minutes'          => IdleReminder::ThreeMinutes,
            'usb_monitoring'                 => true,
            'git_remote_monitoring'          => false,
            'members_can_delete_screenshots' => false,
        ]);
        MonitoringSetting::storeForRole($role, [
            ...MonitoringSetting::clearedValues(),
            'blur_screenshots'            => true,
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes,
        ]);
        MonitoringSetting::storeForUser($member, [
            ...MonitoringSetting::clearedValues(),
            'idle_reminder_minutes' => IdleReminder::TenMinutes,
            'usb_monitoring'        => false,
        ]);

        return new MemberMonitoringResource($member, $role)->resolve(request());
    });

    expect($payload)->toBe([
        'effective'     => ['screenshotCapture' => true, 'blurScreenshots' => true, 'screenshotInterval' => 15, 'idleReminder' => 10, 'usbMonitoring' => false, 'gitRemoteMonitoring' => false],
        'overrides'     => ['screenshotCapture' => null, 'blurScreenshots' => null, 'screenshotInterval' => null, 'idleReminder' => 10, 'usbMonitoring' => false, 'gitRemoteMonitoring' => null],
        'sources'       => ['screenshotCapture' => 'organization', 'blurScreenshots' => 'role', 'screenshotInterval' => 'role', 'idleReminder' => 'member', 'usbMonitoring' => 'member', 'gitRemoteMonitoring' => 'organization'],
        'inheritedFrom' => ['screenshotCapture' => 'organization', 'blurScreenshots' => 'role', 'screenshotInterval' => 'role', 'idleReminder' => 'organization', 'usbMonitoring' => 'organization', 'gitRemoteMonitoring' => 'organization'],
        'inherited'     => ['screenshotCapture' => true, 'blurScreenshots' => true, 'screenshotInterval' => 15, 'idleReminder' => 3, 'usbMonitoring' => true, 'gitRemoteMonitoring' => false],
    ]);
});
