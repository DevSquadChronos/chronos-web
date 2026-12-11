<?php

declare(strict_types = 1);

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\MonitoringLayer;
use App\Enums\MonitoringScope;
use App\Enums\MonitoringSection;
use App\Enums\OrganizationPermission;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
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
        'usb_monitoring'                 => true,
        'git_remote_monitoring'          => true,
        'members_can_delete_screenshots' => true,
    ], $overrides);
}

test('the monitoring settings page is displayed for the owner', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('monitoring.edit', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/monitoring'));
});

test('an organization with no saved row resolves to the system defaults', function (): void {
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

test('an owner can save every monitoring setting', function (): void {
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

test('saving twice updates the same row instead of creating a second', function (): void {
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

test('the database refuses a second organization scope row', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $row = fn() => [
        'organization_id'    => $organization->id,
        'scope_type'         => MonitoringScope::Organization->value,
        'scope_id'           => $organization->id,
        'screenshot_capture' => true,
        'created_at'         => now(),
        'updated_at'         => now(),
    ];

    $organization->run(function () use ($row): void {
        DB::table('monitoring_settings')->insert($row());

        expect(fn() => DB::table('monitoring_settings')->insert($row()))
            ->toThrow(QueryException::class)
            ->and(DB::table('monitoring_settings')->count())->toBe(1);
    });
});

test('turning screenshot capture off keeps the submitted blur and interval values', function (): void {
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

test('a screenshot interval outside the allowed set is refused', function (mixed $interval): void {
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

test('an idle reminder outside the allowed set is refused', function (mixed $idle): void {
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

test('every allowed screenshot interval is accepted', function (ScreenshotInterval $interval): void {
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

test('every allowed idle reminder is accepted', function (IdleReminder $idle): void {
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

test('every monitoring setting is required', function (string $field): void {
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
    'usb_monitoring',
    'git_remote_monitoring',
    'members_can_delete_screenshots',
]);

test('a member who is not the owner cannot view or change monitoring settings', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role)]);

    actingAs($member)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertForbidden();

    actingAs($member)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload())
        ->assertForbidden();

    expect($organization->run(fn() => MonitoringSetting::query()->count()))->toBe(0);
})->with([
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('holding ManageOrganization is enough to reach monitoring settings', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    expect($admin->hasOrganizationPermission($organization, OrganizationPermission::ManageOrganization))->toBeTrue()
        ->and($admin->can('updateMonitoring', $organization))->toBeTrue()
        ->and($owner->can('updateMonitoring', $organization))->toBeTrue();
});

test('a member holding only ManageOrganization can view and update monitoring settings', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Settings Manager', 'slug' => 'settings-manager']);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageOrganization->value]);

        return $role;
    });

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role->slug)]);

    actingAs($member)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertOk();

    actingAs($member)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload())
        ->assertSessionHasNoErrors();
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
        'usb_monitoring'              => null,
        'git_remote_monitoring'       => null,
    ], $overrides);
}

test('a role with no override resolves exactly like the organization', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload())
        ->assertSessionHasNoErrors();

    $organization->run(function (): void {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        $withRole    = new ResolveMonitoringSettings()->handle($role);
        $withoutRole = new ResolveMonitoringSettings()->handle();

        expect($withRole)->toEqual($withoutRole);
    });
});

test('a field set on a role wins over the organization', function (): void {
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

    $organization->run(function () use ($role): void {
        $resolved = new ResolveMonitoringSettings()->handle($role);

        expect($resolved['blurScreenshots'])->toBeTrue()
            ->and($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FiveMinutes);
    });
});

test('a field left inheriting on a role follows the organization when it later changes', function (): void {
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

    $organization->run(function () use ($role): void {
        $resolved = new ResolveMonitoringSettings()->handle($role);

        expect($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes)
            ->and($resolved['blurScreenshots'])->toBeTrue();
    });
});

test('an override on one role does not affect another role', function (): void {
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

    $organization->run(function () use ($member, $manager): void {
        expect(new ResolveMonitoringSettings()->handle($member)['blurScreenshots'])->toBeTrue()
            ->and(new ResolveMonitoringSettings()->handle($manager)['blurScreenshots'])->toBeFalse();
    });
});

test('the screenshot deletion policy always comes from the organization', function (): void {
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

    $organization->run(function () use ($role): void {
        expect(new ResolveMonitoringSettings()->handle($role)['membersCanDeleteScreenshots'])->toBeTrue();
    });
});

test('only the fields explicitly set become overrides', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'idle_reminder_minutes' => IdleReminder::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role): void {
        $override = MonitoringSetting::forRole($role);

        expect($override)->not->toBeNull()
            ->and($override->idle_reminder_minutes)->toBe(IdleReminder::FifteenMinutes)
            ->and($override->screenshot_capture)->toBeNull()
            ->and($override->blur_screenshots)->toBeNull()
            ->and($override->screenshot_interval_minutes)->toBeNull();
    });
});

test('setting every field back to inherit removes the role override row', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $role         = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());
    $url          = route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]);

    actingAs($user)->put($url, roleOverridePayload(['blur_screenshots' => true]))->assertSessionHasNoErrors();

    $organization->run(fn() => expect(MonitoringSetting::forRole($role))->not->toBeNull());

    actingAs($user)->put($url, roleOverridePayload())->assertSessionHasNoErrors();

    $organization->run(function () use ($role): void {
        expect(MonitoringSetting::forRole($role))->toBeNull()
            ->and(MonitoringSetting::query()->count())->toBe(0);
    });
});

test('a role override outside the allowed sets is refused', function (string $field, mixed $value): void {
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

test('an omitted field is refused rather than read as inherit', function (string $field): void {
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
    'usb_monitoring',
    'git_remote_monitoring',
]);

test('a member who is not the owner cannot override a role', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $target       = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role)]);

    actingAs($member)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $target->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertForbidden();

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
})->with([
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('a role id that does not exist in this organization is refused with not found', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => 999999]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertNotFound();
});

test('a role override in one organization never reaches another organization roles', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $first = $user->currentOrganization;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Second Organization'])
        ->assertSessionHasNoErrors();

    $second = Organization::where('name', 'Second Organization')->firstOrFail();

    $roleId = $first->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()->id);

    expect($second->run(fn() => Role::query()->whereKey($roleId)->exists()))->toBeFalse();

    actingAs($user)
        ->put(route('monitoring.roles.update', ['organization' => $first->slug, 'role' => $roleId]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $first->run(fn() => expect(MonitoringSetting::query()->where('scope_id', $roleId)->count())->toBe(1));
    $second->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
});

test('the monitoring page lists every role with its effective settings and overrides', function (): void {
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
        ->assertInertia(function (Assert $page) use ($roleCount, $role): void {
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

function memberOf(Organization $organization, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role)]);

    return $member;
}

/** @return array<int, array<string, mixed>> */
function memberMonitoringRows(TestResponse $response): array
{
    /** @var array<string, mixed> $members */
    $members = $response->viewData('page')['props']['members'];

    /** @var array<int, array<string, mixed>> $data */
    $data = $members['data'];

    return $data;
}

/** @return array<string, mixed> */
function memberMonitoringRow(TestResponse $response, User $member): array
{
    /** @var array<string, mixed> $row */
    $row = collect(memberMonitoringRows($response))->firstWhere('id', $member->id);

    expect($row)->not->toBeNull();

    return $row;
}

function developerRole(Organization $organization): Role
{
    return $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail());
}

test('a member with no override resolves exactly like their role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        $resolver = new ResolveMonitoringSettings();

        expect($resolver->handle($role, $member))->toEqual($resolver->handle($role));
    });
});

test('member values beat role and organization values field by field', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_capture'          => true,
            'blur_screenshots'            => false,
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
            'idle_reminder_minutes'       => IdleReminder::ThreeMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
            'idle_reminder_minutes'       => IdleReminder::TenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'idle_reminder_minutes' => IdleReminder::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        $resolved = new ResolveMonitoringSettings()->handle($role, $member);

        expect($resolved['idleReminder'])->toBe(IdleReminder::FifteenMinutes)
            ->and($resolved['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes)
            ->and($resolved['blurScreenshots'])->toBeFalse()
            ->and($resolved['screenshotCapture'])->toBeTrue();
    });
});

test('overriding one member leaves another member of the same role alone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $first        = memberOf($organization);
    $second       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $first->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $first, $second): void {
        $resolver = new ResolveMonitoringSettings();

        expect($resolver->handle($role, $first)['blurScreenshots'])->toBeTrue()
            ->and($resolver->handle($role, $second)['blurScreenshots'])->toBeFalse();
    });
});

test('each field reports the layer that supplied it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        $sources = new ResolveMonitoringSettings()->sources($role, $member);

        expect($sources['blurScreenshots'])->toBe(MonitoringLayer::Member)
            ->and($sources['screenshotInterval'])->toBe(MonitoringLayer::Role)
            ->and($sources['screenshotCapture'])->toBe(MonitoringLayer::Organization)
            ->and($sources['idleReminder'])->toBe(MonitoringLayer::Organization);
    });
});

test('with nothing set anywhere every source is the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    $organization->run(function () use ($role, $member): void {
        $sources = new ResolveMonitoringSettings()->sources($role, $member);

        expect($sources['screenshotCapture'])->toBe(MonitoringLayer::Organization)
            ->and($sources['blurScreenshots'])->toBe(MonitoringLayer::Organization)
            ->and($sources['screenshotInterval'])->toBe(MonitoringLayer::Organization)
            ->and($sources['idleReminder'])->toBe(MonitoringLayer::Organization);
    });
});

test('only the fields explicitly set become member overrides', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'screenshot_capture' => false,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($member): void {
        $override = MonitoringSetting::forUser($member);

        expect($override)->not->toBeNull()
            ->and($override->screenshot_capture)->toBeFalse()
            ->and($override->blur_screenshots)->toBeNull()
            ->and($override->idle_reminder_minutes)->toBeNull();
    });
});

test('setting every member field back to inherit removes the row', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $url          = route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]);

    actingAs($owner)->put($url, roleOverridePayload(['blur_screenshots' => true]))->assertSessionHasNoErrors();

    $organization->run(fn() => expect(MonitoringSetting::forUser($member))->not->toBeNull());

    actingAs($owner)->put($url, roleOverridePayload())->assertSessionHasNoErrors();

    $organization->run(fn() => expect(MonitoringSetting::forUser($member))->toBeNull());
});

test('a user who is not a member of the organization cannot be overridden', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $stranger->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertNotFound();

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
});

test('a member who is not the owner cannot override another member', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $actor = memberOf($organization, $role);

    actingAs($actor)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertForbidden();

    actingAs($actor)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertForbidden();

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
})->with([
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('the monitoring member list is paginated', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    foreach (range(1, 14) as $index) {
        memberOf($organization);
    }

    $response = actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertOk();

    /** @var array<string, mixed> $members */
    $members = $response->viewData('page')['props']['members'];

    expect(memberMonitoringRows($response))->toHaveCount(10)
        ->and($members['total'])->toBe(15)
        ->and($members['last_page'])->toBe(2);

    $secondPage = actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug, 'membersPage' => 2]))
        ->assertOk();

    expect(memberMonitoringRows($secondPage))->toHaveCount(5);
});

test('the monitoring member list can be searched by name or email', function (string $field): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $needle = User::factory()->create([
        'name'                    => 'Zubeida Karvalho',
        'email'                   => 'zubeida.karvalho@example.test',
        'current_organization_id' => $organization->id,
    ]);
    $organization->users()->attach($needle, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    memberOf($organization);

    $response = actingAs($owner)
        ->get(route('monitoring.edit', [
            'organization'  => $organization->slug,
            'membersSearch' => $field === 'name' ? 'Zubeida' : 'zubeida.karvalho@',
        ]))
        ->assertOk();

    $rows = memberMonitoringRows($response);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['id'])->toBe($needle->id);
})->with(['name', 'email']);

test('a search that matches nobody returns an empty member list', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    memberOf($organization);

    $response = actingAs($owner)
        ->get(route('monitoring.edit', [
            'organization'  => $organization->slug,
            'membersSearch' => 'nobody-matches-this-string',
        ]))
        ->assertOk();

    expect(memberMonitoringRows($response))->toBeEmpty();
});

test('the member search never reaches across organizations', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create(['name' => 'Zubeida Karvalho']);

    $response = actingAs($owner)
        ->get(route('monitoring.edit', [
            'organization'  => $organization->slug,
            'membersSearch' => 'Zubeida',
        ]))
        ->assertOk();

    expect(collect(memberMonitoringRows($response))->pluck('id'))->not->toContain($stranger->id);
});

test('a member override outside the allowed sets is refused', function (string $field, mixed $value): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    actingAs($owner)
        ->put(
            route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]),
            roleOverridePayload([$field => $value])
        )
        ->assertSessionHasErrors($field);

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
})->with([
    'interval seven minutes' => ['screenshot_interval_minutes', 7],
    'idle four minutes'      => ['idle_reminder_minutes', 4],
]);

test('an omitted member field is refused rather than read as inherit', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $payload = roleOverridePayload();
    unset($payload['blur_screenshots']);

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), $payload)
        ->assertSessionHasErrors('blur_screenshots');
});

test('the same user holds independent monitoring overrides in two organizations', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $first  = $owner->currentOrganization;
    $member = memberOf($first);

    actingAs($owner)
        ->post(route('organizations.store'), ['name' => 'Second Organization'])
        ->assertSessionHasNoErrors();

    $second = Organization::where('name', 'Second Organization')->firstOrFail();
    $second->users()->attach($member, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $first->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    $first->run(fn() => expect(MonitoringSetting::forUser($member))->not->toBeNull());
    $second->run(fn() => expect(MonitoringSetting::forUser($member))->toBeNull());
});

test('the monitoring page exposes each member with effective values and sources', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $row = memberMonitoringRow(
        actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug]))->assertOk(),
        $member,
    );

    expect($row['effective']['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes->value)
        ->and($row['sources']['screenshotInterval'])->toBe(MonitoringLayer::Role->value)
        ->and($row['sources']['blurScreenshots'])->toBe(MonitoringLayer::Organization->value)
        ->and($row['overrides']['screenshotInterval'])->toBeNull();
});

test('inheritedFrom reports the layer under the member override, not the member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
            'blur_screenshots'            => true,
        ]))
        ->assertSessionHasNoErrors();

    $row = memberMonitoringRow(
        actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug])),
        $member,
    );

    expect($row['sources']['screenshotInterval'])->toBe(MonitoringLayer::Member->value)
        ->and($row['inheritedFrom']['screenshotInterval'])->toBe(MonitoringLayer::Role->value)
        ->and($row['sources']['blurScreenshots'])->toBe(MonitoringLayer::Member->value)
        ->and($row['inheritedFrom']['blurScreenshots'])->toBe(MonitoringLayer::Organization->value);
});

test('clearing a role removes its override row and restores inheritance', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $from = route('monitoring.edit', [
        'organization' => $organization->slug,
        'section'      => MonitoringSection::Role->value,
    ]);

    actingAs($owner)
        ->from($from)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertRedirect($from);

    $organization->run(function () use ($role): void {
        expect(MonitoringSetting::forRole($role))->toBeNull();

        $resolver = new ResolveMonitoringSettings();

        expect($resolver->handle($role))->toEqual($resolver->handle());
    });
});

test('a cleared role keeps following the organization when it changes later', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role): void {
        $resolver = new ResolveMonitoringSettings();

        expect($resolver->handle($role)['screenshotInterval'])->toBe(ScreenshotInterval::FiveMinutes)
            ->and($resolver->sources($role)['screenshotInterval'])->toBe(MonitoringLayer::Organization);
    });
});

test('clearing a member removes their override row and restores inheritance', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        expect(MonitoringSetting::forUser($member))->toBeNull();

        $resolver = new ResolveMonitoringSettings();

        expect($resolver->handle($role, $member))->toEqual($resolver->handle($role));
    });
});

test('clearing a role leaves its members own overrides intact', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        expect(MonitoringSetting::forRole($role))->toBeNull()
            ->and(MonitoringSetting::forUser($member))->not->toBeNull()
            ->and(new ResolveMonitoringSettings()->handle($role, $member)['blurScreenshots'])->toBeTrue();
    });
});

test('clearing a member leaves their role overrides intact', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        expect(MonitoringSetting::forRole($role))->not->toBeNull()
            ->and(new ResolveMonitoringSettings()->handle($role, $member)['screenshotInterval'])
            ->toBe(ScreenshotInterval::FifteenMinutes);
    });
});

test('clearing twice is a no-op rather than an error', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);
    $url          = route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]);

    actingAs($owner)->delete($url)->assertSessionHasNoErrors();
    actingAs($owner)->delete($url)->assertSessionHasNoErrors();

    $organization->run(fn() => expect(MonitoringSetting::query()->count())->toBe(0));
});

test('clearing a member override is refused for a user who is not a member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $stranger->id]))
        ->assertNotFound();
});

test('clearing a role override is refused for a role id that does not exist here', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => 999999]))
        ->assertNotFound();
});

test('clearing overrides on both layers is refused for anyone but the owner', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $developer    = developerRole($organization);

    $actor = memberOf($organization, $role);

    actingAs($actor)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $developer->id]))
        ->assertForbidden();

    actingAs($actor)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertForbidden();
})->with([
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('clearing a member override returns to the section the owner was on', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $from = route('monitoring.edit', [
        'organization' => $organization->slug,
        'section'      => MonitoringSection::Person->value,
    ]);

    actingAs($owner)
        ->from($from)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect($from);
});

test('a role exposes the values it would fall back to', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(function (Assert $page) use ($role): void {
            $roles     = collect($page->toArray()['props']['roles']);
            $developer = $roles->firstWhere('id', $role->id);

            expect($developer['effective']['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes->value)
                ->and($developer['inherited']['screenshotInterval'])->toBe(ScreenshotInterval::FiveMinutes->value);
        });
});

test('a member falls back to their role rather than the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::TenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'screenshot_interval_minutes' => ScreenshotInterval::FifteenMinutes->value,
        ]))
        ->assertSessionHasNoErrors();

    $row = memberMonitoringRow(
        actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug])),
        $member,
    );

    expect($row['effective']['screenshotInterval'])->toBe(ScreenshotInterval::FifteenMinutes->value)
        ->and($row['inherited']['screenshotInterval'])->toBe(ScreenshotInterval::TenMinutes->value);
});

test('monitoring settings are isolated per organization', function (): void {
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

test('the monitoring page lists every member of the organization with their role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $response = actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertOk();

    expect(memberMonitoringRows($response))->toHaveCount(2);

    $row = memberMonitoringRow($response, $member);

    expect($row['name'])->toBe($member->name)
        ->and($row['roleName'])->not->toBeNull()
        ->and($row['overrides']['screenshotCapture'])->toBeNull();
});

test('the monitoring page does not list members of another organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    $response = actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertOk();

    expect(collect(memberMonitoringRows($response))->pluck('id'))->not->toContain($stranger->id);
});

test('the member detail page carries no monitoring data', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->missing('monitoring'));
});

test('the monitoring page defaults to the organization section', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('section', MonitoringSection::Organization->value));
});

test('the monitoring page opens on the requested section', function (MonitoringSection $section): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug, 'section' => $section->value]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('section', $section->value));
})->with(MonitoringSection::cases());

test('an unknown monitoring section is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug, 'section' => 'nope']))
        ->assertSessionHasErrors('section');
});

test('saving a role override returns to the section the owner was on', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);

    $from = route('monitoring.edit', [
        'organization' => $organization->slug,
        'section'      => MonitoringSection::Role->value,
    ]);

    actingAs($owner)
        ->from($from)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect($from);
});

test('saving a member override returns to the section the owner was on', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $from = route('monitoring.edit', [
        'organization' => $organization->slug,
        'section'      => MonitoringSection::Person->value,
    ]);

    actingAs($owner)
        ->from($from)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'blur_screenshots' => true,
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect($from);
});

test('usb monitoring is on by default on the monitoring page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $response = actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug]));

    $response->assertInertia(fn(Assert $page) => $page->where('settings.usbMonitoring', true));

    $row = memberMonitoringRow($response, $member);

    expect($row['effective']['usbMonitoring'])->toBeTrue()
        ->and($row['overrides']['usbMonitoring'])->toBeNull()
        ->and($row['sources']['usbMonitoring'])->toBe(MonitoringLayer::Organization->value)
        ->and($row['inheritedFrom']['usbMonitoring'])->toBe(MonitoringLayer::Organization->value)
        ->and($row['inherited']['usbMonitoring'])->toBeTrue();
});

test('an owner can turn usb monitoring off for the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload(['usb_monitoring' => false]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())['usbMonitoring'])->toBeFalse();

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('settings.usbMonitoring', false));
});

test('usb monitoring must be a boolean', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload(['usb_monitoring' => 'sometimes']))
        ->assertSessionHasErrors('usb_monitoring');
});

test('a role can override usb monitoring and report it on the monitoring page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'usb_monitoring' => false,
        ]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => MonitoringSetting::forRole($role)?->usb_monitoring))->toBeFalse();

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(function (Assert $page) use ($role): void {
            $row = collect($page->toArray()['props']['roles'])->firstWhere('id', $role->id);

            expect($row['effective']['usbMonitoring'])->toBeFalse()
                ->and($row['overrides']['usbMonitoring'])->toBeFalse();
        });
});

test('a member override on usb monitoring beats the role and reports its sources', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'usb_monitoring' => false,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'usb_monitoring' => true,
        ]))
        ->assertSessionHasNoErrors();

    $row = memberMonitoringRow(
        actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug])),
        $member,
    );

    expect($row['effective']['usbMonitoring'])->toBeTrue()
        ->and($row['overrides']['usbMonitoring'])->toBeTrue()
        ->and($row['sources']['usbMonitoring'])->toBe(MonitoringLayer::Member->value)
        ->and($row['inheritedFrom']['usbMonitoring'])->toBe(MonitoringLayer::Role->value)
        ->and($row['inherited']['usbMonitoring'])->toBeFalse();
});

test('clearing role and member overrides also clears usb monitoring', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    $organization->run(function () use ($role, $member): void {
        MonitoringSetting::storeForRole($role, ['usb_monitoring' => false]);
        MonitoringSetting::storeForUser($member, ['usb_monitoring' => false]);
    });

    actingAs($owner)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        expect(MonitoringSetting::forRole($role))->toBeNull()
            ->and(MonitoringSetting::forUser($member))->toBeNull();
    });
});

test('a member who is not the owner cannot change usb monitoring', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    actingAs($member)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload(['usb_monitoring' => false]))
        ->assertForbidden();

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())['usbMonitoring'])->toBeTrue();
});

test('git remote monitoring is on by default on the monitoring page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    $response = actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug]));

    $response->assertInertia(fn(Assert $page) => $page->where('settings.gitRemoteMonitoring', true));

    $row = memberMonitoringRow($response, $member);

    expect($row['effective']['gitRemoteMonitoring'])->toBeTrue()
        ->and($row['overrides']['gitRemoteMonitoring'])->toBeNull()
        ->and($row['sources']['gitRemoteMonitoring'])->toBe(MonitoringLayer::Organization->value)
        ->and($row['inheritedFrom']['gitRemoteMonitoring'])->toBe(MonitoringLayer::Organization->value)
        ->and($row['inherited']['gitRemoteMonitoring'])->toBeTrue();
});

test('an owner can turn git remote monitoring off for the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload(['git_remote_monitoring' => false]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())['gitRemoteMonitoring'])->toBeFalse();

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('settings.gitRemoteMonitoring', false));
});

test('git remote monitoring must be a boolean', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload(['git_remote_monitoring' => 'sometimes']))
        ->assertSessionHasErrors('git_remote_monitoring');
});

test('a role can override git remote monitoring and report it on the monitoring page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'git_remote_monitoring' => false,
        ]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => MonitoringSetting::forRole($role)?->git_remote_monitoring))->toBeFalse();

    actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertInertia(function (Assert $page) use ($role): void {
            $row = collect($page->toArray()['props']['roles'])->firstWhere('id', $role->id);

            expect($row['effective']['gitRemoteMonitoring'])->toBeFalse()
                ->and($row['overrides']['gitRemoteMonitoring'])->toBeFalse();
        });
});

test('a member override on git remote monitoring beats the role and reports its sources', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    actingAs($owner)
        ->put(route('monitoring.roles.update', ['organization' => $organization->slug, 'role' => $role->id]), roleOverridePayload([
            'git_remote_monitoring' => false,
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('monitoring.members.update', ['organization' => $organization->slug, 'user' => $member->id]), roleOverridePayload([
            'git_remote_monitoring' => true,
        ]))
        ->assertSessionHasNoErrors();

    $row = memberMonitoringRow(
        actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug])),
        $member,
    );

    expect($row['effective']['gitRemoteMonitoring'])->toBeTrue()
        ->and($row['overrides']['gitRemoteMonitoring'])->toBeTrue()
        ->and($row['sources']['gitRemoteMonitoring'])->toBe(MonitoringLayer::Member->value)
        ->and($row['inheritedFrom']['gitRemoteMonitoring'])->toBe(MonitoringLayer::Role->value)
        ->and($row['inherited']['gitRemoteMonitoring'])->toBeFalse();
});

test('clearing role and member overrides also clears git remote monitoring', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    $organization->run(function () use ($role, $member): void {
        MonitoringSetting::storeForRole($role, ['git_remote_monitoring' => false]);
        MonitoringSetting::storeForUser($member, ['git_remote_monitoring' => false]);
    });

    actingAs($owner)
        ->delete(route('monitoring.roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->delete(route('monitoring.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($role, $member): void {
        expect(MonitoringSetting::forRole($role))->toBeNull()
            ->and(MonitoringSetting::forUser($member))->toBeNull();
    });
});

test('a member who is not the owner cannot change git remote monitoring', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);

    actingAs($member)
        ->put(route('monitoring.update', ['organization' => $organization->slug]), monitoringPayload(['git_remote_monitoring' => false]))
        ->assertForbidden();

    expect($organization->run(fn() => new ResolveMonitoringSettings()->handle())['gitRemoteMonitoring'])->toBeTrue();
});

test('a monitoring member row carries the uploaded icon instead of the google photo', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = memberOf($organization);
    giveUploadedIcon($member);

    $row = memberMonitoringRow(
        actingAs($owner)->get(route('monitoring.edit', ['organization' => $organization->slug]))->assertOk(),
        $member,
    );

    expectUploadedIcon($row['avatar']);
});

test('the monitoring page runs a constant number of queries regardless of member count', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $visit = fn() => capturedQueries(fn() => actingAs($owner)
        ->get(route('monitoring.edit', ['organization' => $organization->slug]))
        ->assertOk());

    $visit();
    $baseline = $visit();

    foreach (range(1, 8) as $ignored) {
        memberOf($organization);
    }

    $queries = $visit();

    expect($queries)->toHaveSameSize($baseline)
        ->and(queriesTouching($queries, 'monitoring_settings'))->toBe(1);
});

test('preloading only some members still resolves every member correctly', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $preloaded    = memberOf($organization);
    $outside      = memberOf($organization);
    $role         = developerRole($organization);

    $organization->run(function () use ($preloaded, $outside, $role): void {
        MonitoringSetting::storeForOrganization(['usb_monitoring' => false]);
        MonitoringSetting::storeForRole($role, ['blur_screenshots' => true]);
        MonitoringSetting::storeForUser($preloaded, ['idle_reminder_minutes' => IdleReminder::ThreeMinutes->value]);
        MonitoringSetting::storeForUser($outside, ['idle_reminder_minutes' => IdleReminder::TenMinutes->value]);

        $plain   = new ResolveMonitoringSettings();
        $partial = new ResolveMonitoringSettings()->preload([$preloaded->id]);

        $preloadedQueries = capturedQueries(fn() => $partial->handle($role, $preloaded) && $partial->sources($role, $preloaded));
        $outsideQueries   = capturedQueries(fn() => $partial->handle($role, $outside));

        expect($preloadedQueries)->toBeEmpty()
            ->and($outsideQueries)->not->toBeEmpty()
            ->and($partial->handle($role, $preloaded))->toEqual($plain->handle($role, $preloaded))
            ->and($partial->handle($role, $outside))->toEqual($plain->handle($role, $outside))
            ->and($partial->handle($role, $outside)['idleReminder'])->toBe(IdleReminder::TenMinutes)
            ->and($partial->sources($role, $outside))->toEqual($plain->sources($role, $outside));
    });
});

test('the screenshot deletion policy ignores a value stored on a role or member override', function (): void {
    $organization = Organization::factory()->create();
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    $resolved = $organization->run(function () use ($role, $member): array {
        MonitoringSetting::storeForOrganization([...monitoringPayload(), 'members_can_delete_screenshots' => false]);
        MonitoringSetting::storeForRole($role, ['members_can_delete_screenshots' => true]);
        MonitoringSetting::storeForUser($member, ['members_can_delete_screenshots' => true]);

        return new ResolveMonitoringSettings()->handle($role, $member);
    });

    expect($resolved['membersCanDeleteScreenshots'])->toBeFalse();
});

test('a false override wins instead of falling back to the layer below', function (): void {
    $organization = Organization::factory()->create();
    $member       = memberOf($organization);
    $role         = developerRole($organization);

    $resolved = $organization->run(function () use ($role, $member): array {
        MonitoringSetting::storeForOrganization(monitoringPayload([
            'screenshot_capture'    => true,
            'usb_monitoring'        => true,
            'git_remote_monitoring' => true,
        ]));
        MonitoringSetting::storeForRole($role, roleOverridePayload(['git_remote_monitoring' => false, 'usb_monitoring' => true]));
        MonitoringSetting::storeForUser($member, roleOverridePayload(['screenshot_capture' => false, 'usb_monitoring' => false]));

        return new ResolveMonitoringSettings()->handle($role, $member);
    });

    expect($resolved['screenshotCapture'])->toBeFalse()
        ->and($resolved['usbMonitoring'])->toBeFalse()
        ->and($resolved['gitRemoteMonitoring'])->toBeFalse();
});
