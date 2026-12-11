<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

function runGrantViewSecurityEventsMigration(): void
{
    (require database_path('migrations/2026_12_10_142733_grant_view_security_events_to_owner_and_admin_roles.php'))->up();
}

function viewSecurityEventsRowsFor(Organization $organization, string $slug): int
{
    return DB::table('role_permissions')
        ->where('role_id', $organization->roleIdFor($slug))
        ->where('permission', OrganizationPermission::ViewSecurityEvents->value)
        ->count();
}

test('existing owner and admin roles receive View security events, and no other role does', function (): void {
    $organization = Organization::factory()->create();

    $customRole = $organization->run(fn(): Role => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    DB::table('role_permissions')->where('permission', OrganizationPermission::ViewSecurityEvents->value)->delete();

    runGrantViewSecurityEventsMigration();

    expect(viewSecurityEventsRowsFor($organization, DefaultOrganizationRoles::OWNER))->toBe(1)
        ->and(viewSecurityEventsRowsFor($organization, DefaultOrganizationRoles::ADMIN))->toBe(1)
        ->and(viewSecurityEventsRowsFor($organization, DefaultOrganizationRoles::MANAGER))->toBe(0)
        ->and(viewSecurityEventsRowsFor($organization, DefaultOrganizationRoles::MEMBER))->toBe(0)
        ->and(viewSecurityEventsRowsFor($organization, $customRole->slug))->toBe(0);
});

test('running the View security events backfill twice adds no duplicate permission', function (): void {
    $organization = Organization::factory()->create();

    runGrantViewSecurityEventsMigration();
    runGrantViewSecurityEventsMigration();

    expect(viewSecurityEventsRowsFor($organization, DefaultOrganizationRoles::OWNER))->toBe(1)
        ->and(viewSecurityEventsRowsFor($organization, DefaultOrganizationRoles::ADMIN))->toBe(1);
});
