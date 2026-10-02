<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

function grantViewTeamScreencastsMigration(): Migration
{
    return require database_path('migrations/tenant/2026_10_02_120000_grant_view_team_screencasts_to_built_in_roles.php');
}

function stripViewTeamScreencasts(Organization $organization): void
{
    $organization->run(fn() => DB::table('role_permissions')
        ->where('permission', OrganizationPermission::ViewTeamScreencasts->value)
        ->delete());
}

/** @return array<string, bool> */
function viewTeamScreencastsBySlug(Organization $organization): array
{
    return $organization->run(
        fn() => Role::with('rolePermissions')->get()
            ->mapWithKeys(fn(Role $role) => [$role->slug => $role->hasPermission(OrganizationPermission::ViewTeamScreencasts)])
            ->all()
    );
}

test('the backfill grants view team screencasts to owner, admin and manager only', function () {
    $organization = Organization::factory()->create();

    stripViewTeamScreencasts($organization);

    $organization->run(fn() => grantViewTeamScreencastsMigration()->up());

    expect(viewTeamScreencastsBySlug($organization))->toBe([
        DefaultOrganizationRoles::OWNER   => true,
        DefaultOrganizationRoles::ADMIN   => true,
        DefaultOrganizationRoles::MANAGER => true,
        DefaultOrganizationRoles::MEMBER  => false,
        DefaultOrganizationRoles::CUSTOM  => false,
    ]);
});

test('the backfill is idempotent', function () {
    $organization = Organization::factory()->create();

    stripViewTeamScreencasts($organization);

    $organization->run(function () {
        grantViewTeamScreencastsMigration()->up();
        grantViewTeamScreencastsMigration()->up();
    });

    $rows = $organization->run(fn() => DB::table('role_permissions')
        ->where('permission', OrganizationPermission::ViewTeamScreencasts->value)
        ->count());

    expect($rows)->toBe(3);
});

test('the backfill reaches built-in roles an admin renamed or stripped and leaves other permissions alone', function () {
    $organization = Organization::factory()->create();

    stripViewTeamScreencasts($organization);

    $before = $organization->run(function () {
        Role::query()->where('slug', DefaultOrganizationRoles::ADMIN)->update(['name' => 'Chief of Staff']);
        Role::query()->where('slug', DefaultOrganizationRoles::MANAGER)->firstOrFail()
            ->rolePermissions()->where('permission', OrganizationPermission::ManageMembers->value)->delete();

        return DB::table('role_permissions')->count();
    });

    $organization->run(fn() => grantViewTeamScreencastsMigration()->up());

    $after = $organization->run(fn() => DB::table('role_permissions')->count());

    expect($after)->toBe($before + 3)
        ->and(viewTeamScreencastsBySlug($organization)[DefaultOrganizationRoles::ADMIN])->toBeTrue()
        ->and(viewTeamScreencastsBySlug($organization)[DefaultOrganizationRoles::MANAGER])->toBeTrue();
});

test('the backfill does not fail when a built-in role no longer exists', function () {
    $organization = Organization::factory()->create();

    stripViewTeamScreencasts($organization);

    $organization->run(function () {
        Role::query()->where('slug', DefaultOrganizationRoles::MANAGER)->delete();

        grantViewTeamScreencastsMigration()->up();
    });

    expect(viewTeamScreencastsBySlug($organization))->not->toHaveKey(DefaultOrganizationRoles::MANAGER)
        ->and(viewTeamScreencastsBySlug($organization)[DefaultOrganizationRoles::OWNER])->toBeTrue()
        ->and(viewTeamScreencastsBySlug($organization)[DefaultOrganizationRoles::ADMIN])->toBeTrue();
});

test('rolling the backfill back removes the permission from every role', function () {
    $organization = Organization::factory()->create();

    $organization->run(fn() => grantViewTeamScreencastsMigration()->down());

    expect(array_filter(viewTeamScreencastsBySlug($organization)))->toBeEmpty();
});
