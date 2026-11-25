<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

function grantApproveTimeOffMigration(): Migration
{
    return require database_path('migrations/2026_11_24_180140_grant_approve_time_off_to_built_in_roles.php');
}

function stripApproveTimeOff(Organization $organization): void
{
    DB::table('role_permissions')
        ->where('permission', OrganizationPermission::ApproveTimeOff->value)
        ->whereIn('role_id', $organization->roles()->select('id'))
        ->delete();
}

/** @return array<string, bool> */
function approveTimeOffBySlug(Organization $organization): array
{
    return $organization->roles()->with('rolePermissions')->get()
        ->mapWithKeys(fn(Role $role) => [$role->slug => $role->hasPermission(OrganizationPermission::ApproveTimeOff)])
        ->all();
}

test('the backfill grants approve time off to owner, admin and manager only', function (): void {
    $organization = Organization::factory()->create();

    stripApproveTimeOff($organization);

    grantApproveTimeOffMigration()->up();

    $granted = approveTimeOffBySlug($organization);

    ksort($granted);

    expect($granted)->toBe([
        DefaultOrganizationRoles::ADMIN   => true,
        DefaultOrganizationRoles::MANAGER => true,
        DefaultOrganizationRoles::MEMBER  => false,
        DefaultOrganizationRoles::OWNER   => true,
    ]);
});

test('the backfill leaves custom roles alone', function (): void {
    $organization = Organization::factory()->create();

    stripApproveTimeOff($organization);

    $custom = $organization->run(fn() => Role::factory()->create());

    grantApproveTimeOffMigration()->up();

    expect($custom->fresh()->load('rolePermissions')->hasPermission(OrganizationPermission::ApproveTimeOff))->toBeFalse();
});

test('the backfill is idempotent', function (): void {
    $organization = Organization::factory()->create();

    stripApproveTimeOff($organization);

    grantApproveTimeOffMigration()->up();
    grantApproveTimeOffMigration()->up();

    $rows = DB::table('role_permissions')
        ->where('permission', OrganizationPermission::ApproveTimeOff->value)
        ->whereIn('role_id', $organization->roles()->select('id'))
        ->count();

    expect($rows)->toBe(3);
});

test('the backfill reaches renamed or stripped built-in roles, leaves other permissions and keeps role names', function (): void {
    $organization = Organization::factory()->create();

    stripApproveTimeOff($organization);

    $organization->roles()->where('slug', DefaultOrganizationRoles::ADMIN)->update(['name' => 'Chief of Staff']);
    $organization->roles()->where('slug', DefaultOrganizationRoles::MANAGER)->firstOrFail()
        ->rolePermissions()->where('permission', OrganizationPermission::ManageMembers->value)->delete();

    $before = DB::table('role_permissions')->count();

    grantApproveTimeOffMigration()->up();

    expect(DB::table('role_permissions')->count())->toBe($before + 3)
        ->and(approveTimeOffBySlug($organization)[DefaultOrganizationRoles::ADMIN])->toBeTrue()
        ->and($organization->roles()->where('slug', DefaultOrganizationRoles::ADMIN)->value('name'))->toBe('Chief of Staff');
});

test('the backfill does not fail when a built-in role no longer exists', function (): void {
    $organization = Organization::factory()->create();

    stripApproveTimeOff($organization);

    $organization->roles()->where('slug', DefaultOrganizationRoles::MANAGER)->delete();

    grantApproveTimeOffMigration()->up();

    expect(approveTimeOffBySlug($organization))->not->toHaveKey(DefaultOrganizationRoles::MANAGER)
        ->and(approveTimeOffBySlug($organization)[DefaultOrganizationRoles::OWNER])->toBeTrue()
        ->and(approveTimeOffBySlug($organization)[DefaultOrganizationRoles::ADMIN])->toBeTrue();
});

test('rolling the backfill back removes the permission from the built-in roles only', function (): void {
    $organization = Organization::factory()->create();

    $custom = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ApproveTimeOff)->create());

    grantApproveTimeOffMigration()->down();

    expect(array_keys(array_filter(approveTimeOffBySlug($organization))))->toBe([$custom->slug]);
});
