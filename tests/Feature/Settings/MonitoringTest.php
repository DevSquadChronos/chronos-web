<?php

declare(strict_types = 1);

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\MonitoringScope;
use App\Enums\OrganizationPermission;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use App\Support\Monitoring\ResolvedMonitoringSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/**
 * @return array<string, mixed>
 */
function monitoringPayload(array $overrides = []): array
{
    return array_merge([
        'screenshot_capture'             => true,
        'blur_screenshots'               => true,
        'screenshot_interval_minutes'    => ScreenshotInterval::FifteenMinutes->value,
        'idle_reminder_minutes'          => IdleReminder::ThreeMinutes->value,
        'members_can_delete_screenshots' => true,
    ], $overrides);
}

test('the monitoring settings page is displayed for the owner', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('monitoring.edit', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/monitoring'));
});

test('an organization with no saved row resolves to the system defaults', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $resolved = $organization->run(fn() => new ResolveMonitoringSettings()->handle());
    $defaults = ResolvedMonitoringSettings::defaults();

    expect($resolved->screenshotCapture)->toBe($defaults->screenshotCapture)
        ->and($resolved->blurScreenshots)->toBe($defaults->blurScreenshots)
        ->and($resolved->screenshotInterval)->toBe($defaults->screenshotInterval)
        ->and($resolved->idleReminder)->toBe($defaults->idleReminder)
        ->and($resolved->membersCanDeleteScreenshots)->toBe($defaults->membersCanDeleteScreenshots);

    actingAs($user)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('settings.screenshotCapture', $defaults->screenshotCapture)
                ->where('settings.screenshotInterval', $defaults->screenshotInterval->value)
                ->where('settings.idleReminder', $defaults->idleReminder->value)
        );
});

test('an owner can save every monitoring setting', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('monitoring.edit', ['organization' => $organization->slug]));

    $resolved = $organization->run(fn() => new ResolveMonitoringSettings()->handle());

    expect($resolved->screenshotCapture)->toBeTrue()
        ->and($resolved->blurScreenshots)->toBeTrue()
        ->and($resolved->screenshotInterval)->toBe(ScreenshotInterval::FifteenMinutes)
        ->and($resolved->idleReminder)->toBe(IdleReminder::ThreeMinutes)
        ->and($resolved->membersCanDeleteScreenshots)->toBeTrue();
});

test('saving twice updates the same row instead of creating a second', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $url          = route('monitoring.update', ['organization' => $organization->slug]);

    actingAs($user)->put($url, monitoringPayload())->assertSessionHasNoErrors();
    actingAs($user)->put($url, monitoringPayload([
        'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
    ]))->assertSessionHasNoErrors();

    $rows = $organization->run(fn() => MonitoringSetting::query()->count());

    expect($rows)->toBe(1);

    $resolved = $organization->run(fn() => new ResolveMonitoringSettings()->handle());

    expect($resolved->screenshotInterval)->toBe(ScreenshotInterval::FiveMinutes);
});

test('the database refuses a second organization scope row', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $row = fn() => [
        'scope_type'         => MonitoringScope::Organization->value,
        'scope_id'           => MonitoringSetting::ORGANIZATION_SCOPE_ID,
        'screenshot_capture' => true,
        'created_at'         => now(),
        'updated_at'         => now(),
    ];

    $organization->run(function () use ($row) {
        DB::table('monitoring_settings')->insert($row());

        expect(fn() => DB::table('monitoring_settings')->insert($row()))
            ->toThrow(QueryException::class);

        expect(DB::table('monitoring_settings')->count())->toBe(1);
    });
});

test('turning screenshot capture off keeps the submitted blur and interval values', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_capture' => false,
        ]))
        ->assertSessionHasNoErrors();

    $resolved = $organization->run(fn() => new ResolveMonitoringSettings()->handle());

    expect($resolved->screenshotCapture)->toBeFalse()
        ->and($resolved->blurScreenshots)->toBeTrue()
        ->and($resolved->screenshotInterval)->toBe(ScreenshotInterval::FifteenMinutes);
});

test('a screenshot interval outside the allowed set is refused', function (mixed $interval) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => $interval,
        ]))
        ->assertSessionHasErrors('screenshot_interval_minutes');

    expect($organization->run(fn() => MonitoringSetting::query()->count()))->toBe(0);
})->with([
    'one minute'    => 1,
    'seven minutes' => 7,
    'an hour'       => 60,
    'zero'          => 0,
    'negative'      => -5,
]);

test('an idle reminder outside the allowed set is refused', function (mixed $idle) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'idle_reminder_minutes' => $idle,
        ]))
        ->assertSessionHasErrors('idle_reminder_minutes');

    expect($organization->run(fn() => MonitoringSetting::query()->count()))->toBe(0);
})->with([
    'one minute'   => 1,
    'four minutes' => 4,
    'an hour'      => 60,
    'zero'         => 0,
]);

test('every allowed screenshot interval is accepted', function (ScreenshotInterval $interval) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => $interval->value,
        ]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())->screenshotInterval)
        ->toBe($interval);
})->with(ScreenshotInterval::cases());

test('every allowed idle reminder is accepted', function (IdleReminder $idle) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'idle_reminder_minutes' => $idle->value,
        ]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())->idleReminder)
        ->toBe($idle);
})->with(IdleReminder::cases());

test('every monitoring setting is required', function (string $field) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $payload = monitoringPayload();
    unset($payload[$field]);

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), $payload)
        ->assertSessionHasErrors($field);
})->with([
    'screenshot_capture',
    'blur_screenshots',
    'screenshot_interval_minutes',
    'idle_reminder_minutes',
    'members_can_delete_screenshots',
]);

test('a member who is not the owner cannot view or change monitoring settings', function (string $role) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => $role]);

    actingAs($member)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertForbidden();

    actingAs($member)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload())
        ->assertForbidden();

    expect($organization->run(fn() => MonitoringSetting::query()->count()))->toBe(0);
})->with([
    'workspace admin' => DefaultOrganizationRoles::ADMIN,
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('holding ManageOrganization is not enough to reach monitoring settings', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    expect($admin->hasOrganizationPermission($organization, OrganizationPermission::ManageOrganization))->toBeTrue()
        ->and($admin->can('updateMonitoring', $organization))->toBeFalse()
        ->and($owner->can('updateMonitoring', $organization))->toBeTrue();
});

test('monitoring settings are isolated per organization', function () {
    $user  = User::factory()->withOrganization()->create();
    $first = $user->currentOrganization;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Second Organization'])
        ->assertSessionHasNoErrors();

    $second = App\Models\Organization::where('name', 'Second Organization')->firstOrFail();

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $first->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $second->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    expect($first->run(fn() => new ResolveMonitoringSettings()->handle())->screenshotInterval)
        ->toBe(ScreenshotInterval::FiveMinutes)
        ->and($second->run(fn() => new ResolveMonitoringSettings()->handle())->screenshotInterval)
        ->toBe(ScreenshotInterval::FifteenMinutes);
});
