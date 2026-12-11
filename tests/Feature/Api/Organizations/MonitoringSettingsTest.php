<?php

declare(strict_types = 1);

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

function monitoringSettingsUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/monitoring-settings";
}

test('a member with no override anywhere receives the system defaults', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertExactJson([
        'monitoringSettings' => [
            'screenshotCapture'   => true,
            'screenshotInterval'  => ScreenshotInterval::TenMinutes->value,
            'blurScreenshots'     => false,
            'idleReminder'        => IdleReminder::FiveMinutes->value,
            'usbMonitoring'       => true,
            'gitRemoteMonitoring' => true,
        ],
    ]);
});

test('a member with no override inherits the organization-level setting', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization([
            'screenshot_capture'          => false,
            'blur_screenshots'            => true,
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
            'idle_reminder_minutes'       => IdleReminder::TenMinutes->value,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertExactJson([
        'monitoringSettings' => [
            'screenshotCapture'   => false,
            'screenshotInterval'  => ScreenshotInterval::FiveMinutes->value,
            'blurScreenshots'     => true,
            'idleReminder'        => IdleReminder::TenMinutes->value,
            'usbMonitoring'       => true,
            'gitRemoteMonitoring' => true,
        ],
    ]);
});

test('a role override wins over the organization setting for a member with that role', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, [
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.screenshotInterval', ScreenshotInterval::FifteenMinutes->value);
});

test('a personal override wins over both the role and the organization setting', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['blur_screenshots' => false]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
        MonitoringSetting::storeForRole($role, ['blur_screenshots' => false]);

        MonitoringSetting::storeForUser($member, ['blur_screenshots' => true]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.blurScreenshots', true);
});

test('a member with no override anywhere receives the default idle reminder', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.idleReminder', IdleReminder::FiveMinutes->value);
});

test('a member with no override inherits the organization-level idle reminder', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization([
            'idle_reminder_minutes' => IdleReminder::FifteenMinutes->value,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.idleReminder', IdleReminder::FifteenMinutes->value);
});

test('a role idle reminder override wins over the organization setting for a member with that role', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization([
            'idle_reminder_minutes' => IdleReminder::FifteenMinutes->value,
        ]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, [
            'idle_reminder_minutes' => IdleReminder::TenMinutes->value,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.idleReminder', IdleReminder::TenMinutes->value);
});

test('a personal idle reminder override wins over both the role and the organization setting', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['idle_reminder_minutes' => IdleReminder::FifteenMinutes->value]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
        MonitoringSetting::storeForRole($role, ['idle_reminder_minutes' => IdleReminder::TenMinutes->value]);

        MonitoringSetting::storeForUser($member, ['idle_reminder_minutes' => IdleReminder::ThreeMinutes->value]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.idleReminder', IdleReminder::ThreeMinutes->value);
});

test('a member with no override anywhere has usb monitoring enabled by default', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.usbMonitoring', true);
});

test('a member with no override inherits the organization-level usb monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization(['usb_monitoring' => false]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.usbMonitoring', false);
});

test('a role usb monitoring override wins over the organization setting for a member with that role', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization(['usb_monitoring' => true]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, ['usb_monitoring' => false]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.usbMonitoring', false);
});

test('a personal usb monitoring override wins over both the role and the organization setting', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['usb_monitoring' => false]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
        MonitoringSetting::storeForRole($role, ['usb_monitoring' => false]);

        MonitoringSetting::storeForUser($member, ['usb_monitoring' => true]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.usbMonitoring', true);
});

test('a member with no override anywhere has git remote monitoring enabled by default', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.gitRemoteMonitoring', true);
});

test('a member with no override inherits the organization-level git remote monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization(['git_remote_monitoring' => false]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.gitRemoteMonitoring', false);
});

test('a role git remote monitoring override wins over the organization setting for a member with that role', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization(['git_remote_monitoring' => true]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, ['git_remote_monitoring' => false]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.gitRemoteMonitoring', false);
});

test('a personal git remote monitoring override wins over both the role and the organization setting', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['git_remote_monitoring' => false]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
        MonitoringSetting::storeForRole($role, ['git_remote_monitoring' => false]);

        MonitoringSetting::storeForUser($member, ['git_remote_monitoring' => true]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.gitRemoteMonitoring', true);
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $response = $this->getJson(monitoringSettingsUrl($organization));

    $response->assertStatus(401);
});

test('a member of another organization is refused', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($outsider))->getJson(monitoringSettingsUrl($organization));

    $response->assertStatus(403);
});

test('a deactivated member is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertStatus(403);
});

test('an unknown organization slug is refused', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl('not-a-real-slug'));

    $response->assertStatus(404);
});

test('a refused request never queries the tenant monitoring_settings table', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $organization->run(function (): void {
        MonitoringSetting::storeForOrganization(['blur_screenshots' => true]);
    });

    $queries = capturedQueries(function () use ($outsider, $organization): void {
        $this->withHeaders(tokenHeaderFor($outsider))
            ->getJson(monitoringSettingsUrl($organization))
            ->assertStatus(403);
    });

    expect(queriesTouching($queries, 'monitoring_settings'))->toBe(0);
});
