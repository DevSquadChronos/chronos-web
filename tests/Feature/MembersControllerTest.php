<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers sees active members and pending invitations', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Manager Person']);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    $customRole = $organization->run(function () {
        $role = Role::create(['name' => 'Support Lead', 'slug' => 'support-lead-xyz']);

        $role->rolePermissions()->create(['permission' => 'manage members']);

        return $role;
    });

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'pending@example.com',
        'role'            => DefaultOrganizationRoles::ADMIN,
        'invited_by'      => $owner->id,
    ]);

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'custom-pending@example.com',
        'role'            => $customRole->slug,
        'invited_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members')
                ->has('members.data', 2)
                ->has('pendingInvitations.data', 2)
                ->where('pendingInvitations.data.0.role', 'Support Lead')
                ->where('pendingInvitations.data.0.permissions', ['manage members'])
                ->where('pendingInvitations.data.1.role', 'Workspace Admin')
                ->where(
                    'pendingInvitations.data.1.permissions',
                    fn($permissions) => collect($permissions)->contains('manage members')
                )
                ->has('roles', 5)
                ->has('permissions', 4)
                ->where('canCreateRole', true)
                ->where(
                    'members.data',
                    fn($members) => collect($members)->firstWhere('role', 'Product Manager')['permissions'] === ['manage members']
                )
        );
});

test('canCreateRole is false for a user with ManageMembers but without ManageRoles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page->where('canCreateRole', false));
});

test('canView reflects viewMemberDetail authorization for each member row', function () {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Owner Person']);
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Admin Person']);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Member Person']);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($admin)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members')
                ->where(
                    'members.data',
                    fn($members) => collect($members)->firstWhere('name', 'Owner Person')['canView'] === true
                        && collect($members)->firstWhere('name', 'Admin Person')['canView'] === true
                        && collect($members)->firstWhere('name', 'Member Person')['canView'] === true
                )
        );

    $manager = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Manager Person']);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members')
                ->where(
                    'members.data',
                    fn($members) => collect($members)->every(fn($row) => $row['canView'] === false)
                )
        );
});

test('a user without ManageMembers cannot view the members page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('the member detail page shows role, assignable roles, and permission sources', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Jamie Rivera']);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    App\Models\OrganizationUserPermissionOverride::create([
        'organization_id' => $organization->id,
        'user_id'         => $member->id,
        'permission'      => App\Enums\OrganizationPermission::ManageMembers,
        'granted'         => true,
    ]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('member.name', 'Jamie Rivera')
                ->where('member.role', DefaultOrganizationRoles::MEMBER)
                ->where('roles', fn($roles) => collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
                ->where(
                    'permissions',
                    fn($permissions) => collect($permissions)->firstWhere('key', 'manage members')['granted'] === true
                        && collect($permissions)->firstWhere('key', 'manage members')['overridden'] === true
                )
                ->where(
                    'permissions',
                    fn($permissions) => collect($permissions)->firstWhere('key', 'delete organization')['granted'] === false
                        && collect($permissions)->firstWhere('key', 'delete organization')['overridden'] === false
                )
        );
});

test('a user without ManageRoles cannot view the member detail page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($manager)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertForbidden();
});

test('a user with ManageRoles can view but not edit an Owner\'s detail page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $owner->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('canEdit', false)
                ->where('lockedReason', 'owner')
        );
});

test('a user with ManageRoles can view but not edit their own detail page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $admin->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('canEdit', false)
                ->where('lockedReason', 'self')
        );
});

test('a user with ManageRoles can edit a regular member\'s detail page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('canEdit', true)
                ->where('lockedReason', null)
        );
});

test('the member detail page includes the Owner role option when the viewer is an Owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('roles', fn($roles) => collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
        );
});

test('the member detail page includes the Owner role option for a non-Owner viewer with ManageRoles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($admin)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('roles', fn($roles) => collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
        );
});
