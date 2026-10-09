<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers sees active members and pending invitations', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Manager Person']);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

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
                ->has('roles', 6)
                ->has('invitableRoles', 4)
                ->where(
                    'invitableRoles',
                    fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::CUSTOM)
                        && !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER)
                )
                ->has('permissions', count(OrganizationPermission::cases()))
                ->where('canCreateRole', true)
                ->where(
                    'members.data',
                    fn($members) => collect(collect($members)->firstWhere('role', 'Product Manager')['permissions'])->sort()->values()->all() === collect([
                        OrganizationPermission::ManageMembers->value,
                        OrganizationPermission::ManageTeamTime->value,
                        OrganizationPermission::ViewTeamScreencasts->value,
                        OrganizationPermission::ViewTeamDashboard->value,
                        OrganizationPermission::ViewUserDashboard->value,
                    ])->sort()->values()->all()
                )
        );
});

test('pending invitations expose a pending or expired status with the expiration date', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'still-pending@example.com',
        'invited_by'      => $owner->id,
        'expires_at'      => now()->addDays(7),
    ]);

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'already-expired@example.com',
        'invited_by'      => $owner->id,
        'expires_at'      => now()->subDay(),
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn($page) => $page
                ->has('pendingInvitations.data', 2)
                ->where('pendingInvitations.data.0.status', 'expired')
                ->where('pendingInvitations.data.1.status', 'pending')
                ->has('pendingInvitations.data.1.expiresAt')
        );
});

test('members can be filtered by search and role', function () {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Owner Person']);
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Manager Person']);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersSearch' => 'Manager']))
        ->assertInertia(
            fn($page) => $page
                ->has('members.data', 1)
                ->where('members.data.0.name', 'Manager Person')
        );

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersRole' => DefaultOrganizationRoles::MANAGER]))
        ->assertInertia(
            fn($page) => $page
                ->has('members.data', 1)
                ->where('members.data.0.name', 'Manager Person')
        );
});

test('members can be sorted by joined date', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->users()->updateExistingPivot($owner->id, ['created_at' => now()->subDays(10)]);

    $older = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Older Member']);
    $organization->users()->attach($older, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->updateExistingPivot($older->id, ['created_at' => now()->subDays(5)]);

    $newer = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Newer Member']);
    $organization->users()->attach($newer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->updateExistingPivot($newer->id, ['created_at' => now()]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersSort' => 'asc']))
        ->assertInertia(
            fn($page) => $page
                ->where(
                    'members.data',
                    fn($members) => collect($members)->pluck('name')->search('Older Member')
                        < collect($members)->pluck('name')->search('Newer Member')
                )
        );

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersSort' => 'desc']))
        ->assertInertia(
            fn($page) => $page
                ->where(
                    'members.data',
                    fn($members) => collect($members)->pluck('name')->search('Newer Member')
                        < collect($members)->pluck('name')->search('Older Member')
                )
        );
});

test('pending invitations can be filtered by search (email or inviter name) and role', function () {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Owner Person']);
    $organization = $owner->currentOrganization;

    $otherInviter = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Other Inviter']);
    $organization->users()->attach($otherInviter, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'admin-invite@example.com',
        'role'            => DefaultOrganizationRoles::ADMIN,
        'invited_by'      => $owner->id,
    ]);

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'manager-invite@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $otherInviter->id,
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'pendingSearch' => 'admin-invite']))
        ->assertInertia(fn($page) => $page->has('pendingInvitations.data', 1)->where('pendingInvitations.data.0.email', 'admin-invite@example.com'));

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'pendingRole' => DefaultOrganizationRoles::MANAGER]))
        ->assertInertia(fn($page) => $page->has('pendingInvitations.data', 1)->where('pendingInvitations.data.0.email', 'manager-invite@example.com'));

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'pendingSearch' => 'Other Inviter']))
        ->assertInertia(fn($page) => $page->has('pendingInvitations.data', 1)->where('pendingInvitations.data.0.email', 'manager-invite@example.com'));
});

test('pending invitations can be filtered by status', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'still-pending@example.com',
        'invited_by'      => $owner->id,
        'expires_at'      => now()->addDays(7),
    ]);

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'already-expired@example.com',
        'invited_by'      => $owner->id,
        'expires_at'      => now()->subDay(),
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'pendingStatus' => 'pending']))
        ->assertInertia(fn($page) => $page->has('pendingInvitations.data', 1)->where('pendingInvitations.data.0.email', 'still-pending@example.com'));

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'pendingStatus' => 'expired']))
        ->assertInertia(fn($page) => $page->has('pendingInvitations.data', 1)->where('pendingInvitations.data.0.email', 'already-expired@example.com'));

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page->has('pendingInvitations.data', 2));
});

test('canCreateRole is false for a user with ManageMembers but without ManageRoles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page->where('canCreateRole', false));
});

test('canView reflects viewMemberDetail authorization for each member row', function () {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Owner Person']);
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Admin Person']);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Member Person']);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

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
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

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
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('the member detail page shows role, assignable roles, and permission sources', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Jamie Rivera']);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    App\Models\OrganizationUserPermissionOverride::forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $member->id,
        'permission'      => OrganizationPermission::ManageMembers,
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
                ->where('roles', fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
                ->where('roles', fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::CUSTOM))
                ->where(
                    'permissions',
                    fn($permissions) => collect($permissions)->firstWhere('key', 'manage members')['granted'] === true
                        && collect($permissions)->firstWhere('key', 'manage members')['overridden'] === true
                )
                ->where(
                    'permissions',
                    fn($permissions) => collect($permissions)->firstWhere('key', 'manage roles')['granted'] === false
                        && collect($permissions)->firstWhere('key', 'manage roles')['overridden'] === false
                )
        );
});

test('a user without ManageRoles cannot view the member detail page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($manager)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertForbidden();
});

test('a user with ManageRoles can view but not edit an Owner\'s detail page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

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
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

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
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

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

test('the member detail page excludes the Owner role option when the viewer is an Owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('roles', fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
        );
});

test('the member detail page excludes the Owner role option for a non-Owner viewer with ManageRoles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($admin)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('roles', fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
        );
});

test('the members list includes deactivated members by default', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $active = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Still Here']);
    $organization->users()->attach($active, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $gone = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Long Gone']);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('members.total', 3)
                ->where('members.data', fn($members) => collect($members)->pluck('id')->contains($gone->id))
        );
});

test('the members list can be explicitly scoped to all members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $active = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Still Here']);
    $organization->users()->attach($active, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $gone = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Long Gone']);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersStatus' => 'all']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('members.total', 3)
                ->where('members.data', fn($members) => collect($members)->pluck('id')->contains($gone->id))
        );
});

test('the members list can be switched to the deactivated members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Long Gone']);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersStatus' => 'deactivated']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('members.total', 1)
                ->where('members.data.0.id', $gone->id)
                ->where('members.data.0.deactivatedAt', fn($value) => $value !== null)
        );
});

test('the members list can be explicitly scoped to only active members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $active = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Still Here']);
    $organization->users()->attach($active, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $gone = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Long Gone']);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersStatus' => 'active']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('members.total', 2)
                ->where('members.data', fn($members) => collect($members)->pluck('id')->doesntContain($gone->id))
        );
});

test('an unknown members status is rejected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersStatus' => 'banished']))
        ->assertSessionHasErrors('membersStatus');
});

test('the members list reports whether each member can be deactivated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersSearch' => $member->name]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('members.data.0.id', $member->id)
                ->where('members.data.0.canDeactivate', true)
        );
});

test('an owner is reported as not deactivatable', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersSearch' => $owner->name]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('members.data.0.id', $owner->id)
                ->where('members.data.0.canDeactivate', false)
        );
});
