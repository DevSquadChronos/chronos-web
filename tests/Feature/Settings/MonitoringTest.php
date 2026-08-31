<?php

declare(strict_types = 1);

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\MonitoringScope;
use App\Enums\OrganizationPermission;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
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
    $defaults = ResolveMonitoringSettings::defaults();

    expect($resolved['screenshotCapture'])->toBe($defaults['screenshotCapture'])
        ->and($resolved['blurScreenshots'])->toBe($defaults['blurScreenshots'])
        ->and($resolved['screenshotInterval'])->toBe($defaults['screenshotInterval'])
        ->and($resolved['idleReminder'])->toBe($defaults['idleReminder'])
        ->and($resolved['membersCanDeleteScreenshots'])->toBe($defaults['membersCanDeleteScreenshots']);

    actingAs($user)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('settings.screenshotCapture', $defaults['screenshotCapture'])
                ->where('settings.screenshotInterval', $defaults['screenshotInterval']->value)
                ->where('settings.idleReminder', $defaults['idleReminder']->value)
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

    expect($resolved['screenshotCapture'])->toBeTrue()
        ->and($resolved['blurScreenshots'])->toBeTrue()
        ->and($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes)
        ->and($resolved['idleReminder'])->toBe(IdleReminder::ThreeMinutes)
        ->and($resolved['membersCanDeleteScreenshots'])->toBeTrue();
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

    expect($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FiveMinutes);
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

    expect($resolved['screenshotCapture'])->toBeFalse()
        ->and($resolved['blurScreenshots'])->toBeTrue()
        ->and($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes);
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

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())['screenshotInterval'])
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

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())['idleReminder'])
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

/**
 * @return array<string, mixed>
 */
function roleOverridePayload(array $overrides = []): array
{
    return array_merge([
        'screenshot_capture'          => null,
        'blur_screenshots'            => null,
        'screenshot_interval_minutes' => null,
        'idle_reminder_minutes'       => null,
    ], $overrides);
}

test('a role with no override resolves exactly like the organization', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload())
        ->assertSessionHasNoErrors();

    $organization->run(function () {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        $withRole    = new ResolveMonitoringSettings()->handle($role);
        $withoutRole = new ResolveMonitoringSettings()->handle();

        expect($withRole)->toEqual($withoutRole);
    });
});

test('a field set on a role wins over the organization', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'blur_screenshots'            => false,
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $role = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role) {
        $resolved = new ResolveMonitoringSettings()->handle($role);

        expect($resolved['blurScreenshots'])->toBeTrue()
            ->and($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FiveMinutes);
    });
});

test('a field left inheriting on a role follows the organization when it later changes', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role) {
        $resolved = new ResolveMonitoringSettings()->handle($role);

        expect($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes)
            ->and($resolved['blurScreenshots'])->toBeTrue();
    });
});

test('an override on one role does not affect another role', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'blur_screenshots' => false,
        ]))
        ->assertSessionHasNoErrors();

    [$member, $manager] = $organization->run(fn() => [
        Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail(),
        Role::query()->where('slug', DefaultOrganizationRoles::MANAGER)->firstOrFail(),
    ]);

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($member, $manager) {
        expect(new ResolveMonitoringSettings()->handle($member)['blurScreenshots'])->toBeTrue()
            ->and(new ResolveMonitoringSettings()->handle($manager)['blurScreenshots'])->toBeFalse();
    });
});

test('the screenshot deletion policy always comes from the organization', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'members_can_delete_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $role = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_capture' => false,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role) {
        expect(new ResolveMonitoringSettings()->handle($role)['membersCanDeleteScreenshots'])->toBeTrue();
    });
});

test('only the fields explicitly set become overrides', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'idle_reminder_minutes' => IdleReminder::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role) {
        $override = MonitoringSetting::forRole($role);

        expect($override)->not->toBeNull()
            ->and($override->idle_reminder_minutes)->toBe(IdleReminder::FifteenMinutes)
            ->and($override->screenshot_capture)->toBeNull()
            ->and($override->blur_screenshots)->toBeNull()
            ->and($override->screenshot_interval_minutes)->toBeNull();
    });
});

test('setting every field back to inherit removes the role override row', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());
    $url          = route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]);

    actingAs($user)->put($url, roleOverridePayload(['blur_screenshots' => true]))->assertSessionHasNoErrors();

    $organization->run(fn() => expect(MonitoringSetting::forRole($role))->not->toBeNull());

    actingAs($user)->put($url, roleOverridePayload())->assertSessionHasNoErrors();

    $organization->run(function () use ($role) {
        expect(MonitoringSetting::forRole($role))->toBeNull()
            ->and(MonitoringSetting::query()->count())->toBe(0);
    });
});

test('a role override outside the allowed sets is refused', function (string $field, mixed $value) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(
            route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]),
            roleOverridePayload([$field => $value])
        )
        ->assertSessionHasErrors($field);

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
})->with([
    'interval one minute' => ['screenshot_interval_minutes', 1],
    'interval an hour'    => ['screenshot_interval_minutes', 60],
    'idle four minutes'   => ['idle_reminder_minutes', 4],
    'idle an hour'        => ['idle_reminder_minutes', 60],
]);

test('an omitted field is refused rather than read as inherit', function (string $field) {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    $payload = roleOverridePayload();
    unset($payload[$field]);

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), $payload)
        ->assertSessionHasErrors($field);
})->with([
    'screenshot_capture',
    'blur_screenshots',
    'screenshot_interval_minutes',
    'idle_reminder_minutes',
]);

test('a member who is not the owner cannot override a role', function (string $role) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $target       = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => $role]);

    actingAs($member)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $target->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertForbidden();

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
})->with([
    'workspace admin' => DefaultOrganizationRoles::ADMIN,
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('a role id that does not exist in this organization is refused with not found', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => 999999]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertNotFound();
});

test('the same role id in two organizations addresses two independent roles', function () {
    $user  = User::factory()->withOrganization()->create();
    $first = $user->currentOrganization;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Second Organization'])
        ->assertSessionHasNoErrors();

    $second = Organization::where('name', 'Second Organization')->firstOrFail();

    $roleId = $first->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()->id);

    expect($second->run(fn() => Role::query()->whereKey($roleId)->exists()))->toBeTrue();

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $first->slug, 'role' => $roleId]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $first->run(fn() => expect(MonitoringSetting::query()->where('scope_id', $roleId)->count())->toBe(1));
    $second->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
});

test('the monitoring page lists every role with its effective settings and overrides', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'blur_screenshots' => false,
        ]))
        ->assertSessionHasNoErrors();

    $role = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $roleCount = $organization->run(fn() => Role::query()->count());

    actingAs($user)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(function (Assert $page) use ($roleCount, $role) {
            $page->has('roles', $roleCount);

            $roles      = collect($page->toArray()['props']['roles']);
            $overridden = $roles->firstWhere('id', $role->id);
            $inheriting = $roles->first(fn(array $item) => $item['id'] !== $role->id);

            expect($overridden['effective']['blurScreenshots'])->toBeTrue()
                ->and($overridden['overrides']['blurScreenshots'])->toBeTrue()
                ->and($overridden['overrides']['idleReminder'])->toBeNull()
                ->and($inheriting['effective']['blurScreenshots'])->toBeFalse()
                ->and($inheriting['overrides']['blurScreenshots'])->toBeNull();
        });
});

test('monitoring settings are isolated per organization', function () {
    $user  = User::factory()->withOrganization()->create();
    $first = $user->currentOrganization;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Second Organization'])
        ->assertSessionHasNoErrors();

    $second = Organization::where('name', 'Second Organization')->firstOrFail();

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

    expect($first->run(fn() => new ResolveMonitoringSettings()->handle())['screenshotInterval'])
        ->toBe(ScreenshotInterval::FiveMinutes)
        ->and($second->run(fn() => new ResolveMonitoringSettings()->handle())['screenshotInterval'])
        ->toBe(ScreenshotInterval::FifteenMinutes);
});
