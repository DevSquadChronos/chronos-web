<?php

declare(strict_types = 1);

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

test('a member with no override anywhere receives the system defaults', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertExactJson([
        'monitoringSettings' => [
            'screenshotCapture'  => true,
            'screenshotInterval' => ScreenshotInterval::TenMinutes->value,
            'blurScreenshots'    => false,
        ],
    ]);
});

test('a member with no override inherits the organization-level setting', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () {
        MonitoringSetting::storeForOrganization([
            'screenshot_capture'          => false,
            'blur_screenshots'            => true,
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertExactJson([
        'monitoringSettings' => [
            'screenshotCapture'  => false,
            'screenshotInterval' => ScreenshotInterval::FiveMinutes->value,
            'blurScreenshots'    => true,
        ],
    ]);
});

test('a role override wins over the organization setting for a member with that role', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () {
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

test('a personal override wins over both the role and the organization setting', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member) {
        MonitoringSetting::storeForOrganization(['blur_screenshots' => false]);

        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
        MonitoringSetting::storeForRole($role, ['blur_screenshots' => false]);

        MonitoringSetting::storeForUser($member, ['blur_screenshots' => true]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('monitoringSettings.blurScreenshots', true);
});

test('an unauthenticated request is refused', function () {
    $organization = Organization::factory()->create();

    $response = $this->getJson(monitoringSettingsUrl($organization));

    $response->assertStatus(401);
});

test('a member of another organization is refused', function () {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($outsider))->getJson(monitoringSettingsUrl($organization));

    $response->assertStatus(403);
});

test('a deactivated member is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl($organization));

    $response->assertStatus(403);
});

test('an unknown organization slug is refused', function () {
    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(monitoringSettingsUrl('not-a-real-slug'));

    $response->assertStatus(404);
});

test('a refused request never queries the tenant monitoring_settings table', function () {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $organization->run(function () {
        MonitoringSetting::storeForOrganization(['blur_screenshots' => true]);
    });

    $queries = capturedQueries(function () use ($outsider, $organization) {
        $this->withHeaders(tokenHeaderFor($outsider))
            ->getJson(monitoringSettingsUrl($organization))
            ->assertStatus(403);
    });

    expect(queriesTouching($queries, 'monitoring_settings'))->toBe(0);
});
