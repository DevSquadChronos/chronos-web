<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

test('an owner can delete their organization', function () {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $organizationId = $organization->id;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertRedirect(route('onboarding.organization.create'));

    expect(Organization::find($organizationId))->toBeNull();
    expect(DB::connection(config('tenancy.database.central_connection'))->table('organization_user')->where('organization_id', $organizationId)->exists())->toBeFalse();
});

test('deleting an organization destroys its tenant database', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $databaseName    = $organization->database()->getName();
    $databaseManager = $organization->database()->manager();

    expect($databaseManager->databaseExists($databaseName))->toBeTrue();

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    expect($databaseManager->databaseExists($databaseName))->toBeFalse();
});

test('a deleted organization leaves no row behind in any state', function () {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $organizationId = $organization->id;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    $survivingRows = DB::connection(config('tenancy.database.central_connection'))
        ->table('organizations')
        ->where('id', $organizationId)
        ->count();

    expect($survivingRows)->toBe(0);
});

test('a member of a deleted organization is refused with a not found response', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $slug         = $organization->slug;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $slug]), [
            'name' => $organization->name,
        ]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $slug]))
        ->assertNotFound();
});

test('a workspace admin cannot delete the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertForbidden();

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('deleting with the wrong confirmation name fails validation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => 'not the right name',
        ])
        ->assertSessionHasErrors('name');

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('a non-owner role granted every remaining permission still cannot delete the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Super Manager', 'slug' => 'super-manager']);

        foreach ([
            OrganizationPermission::ManageOrganization,
            OrganizationPermission::ManageMembers,
            OrganizationPermission::ManageRoles,
            OrganizationPermission::ManageProjects,
        ] as $permission) {
            $role->rolePermissions()->create(['permission' => $permission->value]);
        }

        return $role;
    });

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => $role->slug]);

    actingAs($member)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertForbidden();

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('the cleanup migration removes stale delete-organization role_permissions rows', function () {
    $organization = Organization::factory()->create();

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Legacy Deleter', 'slug' => 'legacy-deleter']);

        DB::table('role_permissions')->insert([
            'role_id'    => $role->id,
            'permission' => 'delete organization',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $role;
    });

    $organization->run(function () {
        (require database_path('migrations/tenant/2026_09_02_150000_remove_delete_organization_role_permissions.php'))->up();
    });

    $remaining = $organization->run(
        fn() => DB::table('role_permissions')->where('permission', 'delete organization')->count()
    );

    expect($remaining)->toBe(0);

    expect(fn() => $organization->run(fn() => Role::with('rolePermissions')->find($role->id)))
        ->not->toThrow(ValueError::class);
});

test('a member who belongs to another organization is reassigned to it after deletion', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $otherOrganization = Organization::factory()->create();
    $otherOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    expect($member->refresh()->current_organization_id)->toBe($otherOrganization->id);
});

test('a member with no other organization is left without a current organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    expect($member->refresh()->current_organization_id)->toBeNull();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('the owner is redirected to another organization they belong to after deleting the current one', function () {
    $owner                = User::factory()->withOrganization()->create();
    $organizationToDelete = $owner->currentOrganization;

    $otherOrganization = Organization::factory()->create();
    $otherOrganization->users()->attach($owner, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organizationToDelete->slug]), [
            'name' => $organizationToDelete->name,
        ])
        ->assertRedirect($otherOrganization->dashboardUrl());

    expect($owner->refresh()->current_organization_id)->toBe($otherOrganization->id);
});

test('a member whose current organization is not the one being deleted is left untouched', function () {
    $owner                = User::factory()->withOrganization()->create();
    $organizationToDelete = $owner->currentOrganization;

    $olderOrganization   = Organization::factory()->create(['created_at' => now()->subDay()]);
    $currentOrganization = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $currentOrganization->id]);
    $organizationToDelete->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);
    $olderOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);
    $currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organizationToDelete->slug]), [
            'name' => $organizationToDelete->name,
        ]);

    expect($member->refresh()->current_organization_id)->toBe($currentOrganization->id);
});
