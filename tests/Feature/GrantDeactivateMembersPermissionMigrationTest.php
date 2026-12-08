<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

function runGrantDeactivateMembersMigration(): void
{
    (require database_path('migrations/2026_12_02_141455_grant_deactivate_members_to_owner_and_admin_roles.php'))->up();
}

function deactivateMembersRowsFor(Organization $organization, string $slug): int
{
    return DB::table('role_permissions')
        ->where('role_id', $organization->roleIdFor($slug))
        ->where('permission', OrganizationPermission::DeactivateMembers->value)
        ->count();
}

test('existing owner and admin roles receive Deactivate members, and no other role does', function (): void {
    $organization = Organization::factory()->create();

    $customRole = $organization->run(fn(): Role => Role::factory()
        ->withPermissions(OrganizationPermission::ManageMembers)
        ->create(['name' => 'Support Lead', 'slug' => 'support-lead']));

    DB::table('role_permissions')->where('permission', OrganizationPermission::DeactivateMembers->value)->delete();

    runGrantDeactivateMembersMigration();

    expect(deactivateMembersRowsFor($organization, DefaultOrganizationRoles::OWNER))->toBe(1)
        ->and(deactivateMembersRowsFor($organization, DefaultOrganizationRoles::ADMIN))->toBe(1)
        ->and(deactivateMembersRowsFor($organization, DefaultOrganizationRoles::MANAGER))->toBe(0)
        ->and(deactivateMembersRowsFor($organization, DefaultOrganizationRoles::MEMBER))->toBe(0)
        ->and(deactivateMembersRowsFor($organization, $customRole->slug))->toBe(0);
});

test('running the backfill twice adds no duplicate permission', function (): void {
    $organization = Organization::factory()->create();

    runGrantDeactivateMembersMigration();
    runGrantDeactivateMembersMigration();

    expect(deactivateMembersRowsFor($organization, DefaultOrganizationRoles::OWNER))->toBe(1)
        ->and(deactivateMembersRowsFor($organization, DefaultOrganizationRoles::ADMIN))->toBe(1);
});
