<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('a user with ManageMembers sees active members and pending invitations', function (): void {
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
                ->has('roles', 5)
                ->has('invitableRoles', 4)
                ->where(
                    'invitableRoles',
                    fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER)
                )
                ->has('permissions', count(OrganizationPermission::cases()))
                ->where('canCreateRole', true)
                ->where(
                    'members.data',
                    fn($members) => collect(collect($members)->firstWhere('role', 'Product Manager')['permissions'])->sort()->values()->all() === collect([
                        OrganizationPermission::ManageMembers->value,
                        OrganizationPermission::ManageTeamTime->value,
                        OrganizationPermission::ApproveTimeOff->value,
                        OrganizationPermission::ViewTeamScreencasts->value,
                        OrganizationPermission::ViewTeamDashboard->value,
                        OrganizationPermission::ViewUserDashboard->value,
                    ])->sort()->values()->all()
                )
        );
});

test('pending invitations expose a pending or expired status with the expiration date', function (): void {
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

test('members can be filtered by search and role', function (): void {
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

test('members can be sorted by joined date', function (): void {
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

test('pending invitations can be filtered by search (email or inviter name) and role', function (): void {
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

test('pending invitations can be filtered by status', function (): void {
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

test('canCreateRole is false for a user with ManageMembers but without ManageRoles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page->where('canCreateRole', false));
});

test('canView reflects viewMemberDetail authorization for each member row', function (): void {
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

test('a user without ManageMembers cannot view the members page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('the member detail page shows role, assignable roles, and the role permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn(): Role => Role::factory()->withPermissions(OrganizationPermission::ManageMembers)->create());

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'name' => 'Jamie Rivera']);
    $organization->users()->attach($member, ['role_id' => $role->id]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('members/show')
                ->where('member.name', 'Jamie Rivera')
                ->where('member.role', $role->slug)
                ->where('roles', fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::OWNER))
                ->where('permissions', fn($permissions) => collect($permissions)->firstWhere('key', 'manage members')['granted'] === true)
                ->where('permissions', fn($permissions) => collect($permissions)->firstWhere('key', 'manage roles')['granted'] === false)
                ->where('permissions', fn($permissions) => collect($permissions)->every(fn($permission) => !array_key_exists('overridden', $permission)))
        );
});

test('the per-member permission endpoint no longer exists', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($owner)
        ->patch("/{$organization->slug}/members/{$member->id}/permissions", ['permission' => 'manage members', 'granted' => true])
        ->assertNotFound();

    expect($member->refresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeFalse();
});

test('a role created from the members page is offered to invites and self-join domains', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->from(route('members.index', ['organization' => $organization->slug]))
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'QA Lead',
            'permissions' => ['manage projects'],
        ])
        ->assertRedirect(route('members.index', ['organization' => $organization->slug]));

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('invitableRoles', fn($roles) => collect($roles)->pluck('label')->contains('QA Lead'))
                ->where('selfJoinRoles', fn($roles) => collect($roles)->pluck('label')->contains('QA Lead'))
        );
});

test('a user without ManageRoles cannot view the member detail page', function (): void {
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

test('a user with ManageRoles can view but not edit an Owner\'s detail page', function (): void {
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

test('a user with ManageRoles can view but not edit their own detail page', function (): void {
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

test('a user with ManageRoles can edit a regular member\'s detail page', function (): void {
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

test('the member detail page excludes the Owner role option when the viewer is an Owner', function (): void {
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

test('the member detail page excludes the Owner role option for a non-Owner viewer with ManageRoles', function (): void {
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

test('the members list includes deactivated members by default', function (): void {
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

test('the members list can be explicitly scoped to all members', function (): void {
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

test('the members list can be switched to the deactivated members', function (): void {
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

test('the members list can be explicitly scoped to only active members', function (): void {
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

test('an unknown members status is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug, 'membersStatus' => 'banished']))
        ->assertSessionHasErrors('membersStatus');
});

test('the members list reports whether each member can be deactivated', function (): void {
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

test('an owner is reported as not deactivatable', function (): void {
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

test('a product manager is offered no deactivation for any member, while a workspace admin is', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $manager   = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $peer      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $canDeactivate = fn(User $viewer): array => collect(
        actingAs($viewer)->get(route('members.index', ['organization' => $organization->slug]))->inertiaProps('members.data')
    )->pluck('canDeactivate', 'id')->all();

    expect($canDeactivate($manager))->toMatchArray(
        array_fill_keys([$owner->id, $admin->id, $manager->id, $peer->id, $developer->id], false)
    )->and($canDeactivate($admin))->toMatchArray([
        $owner->id     => false,
        $admin->id     => false,
        $manager->id   => true,
        $peer->id      => true,
        $developer->id => true,
    ]);
});

/**
 * Creates an organization with an owner who can view member details and a regular member.
 *
 * @return array{owner: User, organization: Organization, member: User}
 */
function memberDetailSetup(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    return ['owner' => $owner, 'organization' => $organization, 'member' => $member];
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function memberUsbDeviceEventsPayload(User $viewer, Organization $organization, User $member, array $query = []): array
{
    $url = route('members.show', ['organization' => $organization->slug, 'user' => $member->id, ...$query]);

    actingAs($viewer);

    $page = get($url)->viewData('page');

    /** @var array<string, mixed> $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'members/show',
        'X-Inertia-Partial-Data'      => 'usbDeviceEvents',
    ])->viewData('page')['props']['usbDeviceEvents'];

    return $payload;
}

test('the member detail page opens on the roles and permissions tab by default', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('tab', 'roles-permissions')
            ->where('usbVolumeFiles', null)
            ->missing('usbDeviceEvents'));
});

test('the member detail page keeps the usb devices tab selected', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'tab' => 'usb-devices']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('tab', 'usb-devices'));
});

test('an unknown member detail tab is rejected', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'tab' => 'secrets']))
        ->assertSessionHasErrors('tab');
});

test('a member with no usb events gets an empty list', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $payload = memberUsbDeviceEventsPayload($owner, $organization, $member);

    expect($payload['data'])->toBe([])
        ->and($payload['total'])->toBe(0);
});

test('the usb devices list shows only the member events newest first', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();
    $other                                                                    = activeMemberOf($organization);

    [$older, $newer, $sameTimeLater] = $organization->run(function () use ($member, $other) {
        UsbDeviceEvent::factory()->by($other)->create(['occurred_at' => '2026-10-05 10:00:00']);

        return [
            UsbDeviceEvent::factory()->by($member)->create(['occurred_at' => '2026-10-03 10:00:00']),
            UsbDeviceEvent::factory()->by($member)->removed()->create(['occurred_at' => '2026-10-04 10:00:00']),
            UsbDeviceEvent::factory()->by($member)->create(['occurred_at' => '2026-10-03 10:00:00']),
        ];
    });

    $payload = memberUsbDeviceEventsPayload($owner, $organization, $member);

    expect(collect($payload['data'])->pluck('id')->all())->toBe([$newer->id, $sameTimeLater->id, $older->id]);
});

test('each usb event exposes its device details without the volume uuid', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $event = $organization->run(fn() => UsbDeviceEvent::factory()->by($member)->withFileSnapshot(2, true)->create([
        'volume_name'    => 'KINGSTON',
        'vendor'         => 'Kingston',
        'model'          => 'DataTraveler 3.0',
        'vendor_id'      => 2385,
        'product_id'     => 5718,
        'capacity_bytes' => 32_000_000_000,
        'filesystem'     => 'exfat',
        'occurred_at'    => '2026-10-05 17:03:12',
    ]));

    $organization->run(fn() => UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create());

    $item = memberUsbDeviceEventsPayload($owner, $organization, $member)['data'][0];

    expect($item)->toBe([
        'id'                    => $event->id,
        'action'                => 'connected',
        'actionLabel'           => 'Connected',
        'label'                 => 'KINGSTON',
        'deviceIdentifier'      => $event->device_identifier,
        'vendor'                => 'Kingston',
        'model'                 => 'DataTraveler 3.0',
        'vendorId'              => 2385,
        'productId'             => 5718,
        'capacityBytes'         => 32_000_000_000,
        'filesystem'            => 'exfat',
        'fileSnapshotTotal'     => 2,
        'fileSnapshotTruncated' => true,
        'filesReceived'         => 1,
        'occurredAt'            => '2026-10-05T17:03:12+00:00',
    ]);
});

test('the usb event label falls back to the model and then to a generic name', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $organization->run(function () use ($member): void {
        UsbDeviceEvent::factory()->by($member)->create(['volume_name' => null, 'model' => 'Ultra Fit', 'occurred_at' => now()]);
        UsbDeviceEvent::factory()->by($member)->withoutDeviceDetails()->create(['occurred_at' => now()->subMinute()]);
    });

    $labels = collect(memberUsbDeviceEventsPayload($owner, $organization, $member)['data'])->pluck('label')->all();

    expect($labels)->toBe(['Ultra Fit', 'Unnamed device']);
});

test('the usb devices list is paginated', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $organization->run(fn() => UsbDeviceEvent::factory()->by($member)->count(17)->create());

    $firstPage  = memberUsbDeviceEventsPayload($owner, $organization, $member);
    $secondPage = memberUsbDeviceEventsPayload($owner, $organization, $member, ['usbPage' => 2]);

    expect($firstPage['data'])->toHaveCount(15)
        ->and($firstPage['total'])->toBe(17)
        ->and($secondPage['data'])->toHaveCount(2);
});

test('a deactivated member keeps their usb history visible', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $organization->run(fn() => UsbDeviceEvent::factory()->by($member)->create());
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect(memberUsbDeviceEventsPayload($owner, $organization, $member)['data'])->toHaveCount(1);
});

test('the files of a usb event are listed in the files sheet', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $event = $organization->run(function () use ($member) {
        $event = UsbDeviceEvent::factory()->by($member)->withFileSnapshot(3)->create();

        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/Projects', 'name' => 'budget.xlsx']);
        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->directory()->create(['parent_path' => '/', 'name' => 'Projects']);
        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/Projects', 'name' => 'contract.pdf', 'size_bytes' => 482_133]);

        return $event;
    });

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'tab' => 'usb-devices', 'filesEvent' => $event->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('usbVolumeFiles.data', 3)
            ->where('usbVolumeFiles.data.0.parentPath', '/')
            ->where('usbVolumeFiles.data.0.name', 'Projects')
            ->where('usbVolumeFiles.data.0.isDirectory', true)
            ->where('usbVolumeFiles.data.1.name', 'budget.xlsx')
            ->where('usbVolumeFiles.data.2.name', 'contract.pdf')
            ->where('usbVolumeFiles.data.2.sizeBytes', 482_133));
});

test('the files sheet can be searched by name or path', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $event = $organization->run(function () use ($member) {
        $event = UsbDeviceEvent::factory()->by($member)->withFileSnapshot(3)->create();

        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/Finance', 'name' => 'q3.xlsx']);
        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/Photos', 'name' => 'finance-party.jpg']);
        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/Music', 'name' => 'song.mp3']);

        return $event;
    });

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'filesEvent' => $event->id, 'filesSearch' => 'finance']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filesSearch', 'finance')
            ->has('usbVolumeFiles.data', 2));
});

test('the files sheet treats like wildcards in the search literally', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $event = $organization->run(function () use ($member) {
        $event = UsbDeviceEvent::factory()->by($member)->withFileSnapshot(2)->create();

        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/', 'name' => '100%_done.txt']);
        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->create(['parent_path' => '/', 'name' => '100 done.txt']);

        return $event;
    });

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'filesEvent' => $event->id, 'filesSearch' => '%_']))
        ->assertInertia(fn(Assert $page) => $page->has('usbVolumeFiles.data', 1));
});

test('the files sheet is paginated', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $event = $organization->run(function () use ($member) {
        $event = UsbDeviceEvent::factory()->by($member)->withFileSnapshot(55)->create();

        UsbVolumeFile::factory()->for($event, 'usbDeviceEvent')->count(55)->create();

        return $event;
    });

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'filesEvent' => $event->id]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('usbVolumeFiles.data', 50)
            ->where('usbVolumeFiles.total', 55));
});

test('the files of another member usb event cannot be opened', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();
    $other                                                                    = activeMemberOf($organization);

    $event = $organization->run(fn() => UsbDeviceEvent::factory()->by($other)->withFileSnapshot(1)->create());

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'filesEvent' => $event->id]))
        ->assertNotFound();
});

test('a user without ManageRoles cannot open the usb devices tab', function (): void {
    ['organization' => $organization, 'member' => $member] = memberDetailSetup();
    $viewer                                                = activeMemberOf($organization);

    actingAs($viewer)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'tab' => 'usb-devices']))
        ->assertForbidden();
});

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function memberGitRemoteEventsPayload(User $viewer, Organization $organization, User $member, array $query = []): array
{
    $url = route('members.show', ['organization' => $organization->slug, 'user' => $member->id, ...$query]);

    actingAs($viewer);

    $page = get($url)->viewData('page');

    /** @var array<string, mixed> $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'members/show',
        'X-Inertia-Partial-Data'      => 'gitRemoteEvents',
    ])->viewData('page')['props']['gitRemoteEvents'];

    return $payload;
}

test('the git remotes list is deferred until it is requested', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->missing('gitRemoteEvents'));
});

test('the member detail page keeps the git remotes tab selected', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'tab' => 'git-remotes']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('tab', 'git-remotes'));
});

test('a member with no git remote events gets an empty list', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $payload = memberGitRemoteEventsPayload($owner, $organization, $member);

    expect($payload['data'])->toBe([])
        ->and($payload['total'])->toBe(0);
});

test('the git remotes list shows only the member events newest first', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();
    $other                                                                    = activeMemberOf($organization);

    [$older, $newer, $sameTimeLater] = $organization->run(function () use ($member, $other) {
        GitRemoteEvent::factory()->by($other)->create(['occurred_at' => '2026-10-14 10:00:00']);

        return [
            GitRemoteEvent::factory()->by($member)->create(['occurred_at' => '2026-10-12 10:00:00']),
            GitRemoteEvent::factory()->by($member)->removed()->create(['occurred_at' => '2026-10-13 10:00:00']),
            GitRemoteEvent::factory()->by($member)->create(['occurred_at' => '2026-10-12 10:00:00']),
        ];
    });

    $payload = memberGitRemoteEventsPayload($owner, $organization, $member);

    expect(collect($payload['data'])->pluck('id')->all())->toBe([$newer->id, $sameTimeLater->id, $older->id]);
});

test('each git remote event exposes its repository, remote and urls', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $event = $organization->run(fn() => GitRemoteEvent::factory()->by($member)->changed()->create([
        'repository_path' => '/Users/ana/Projects/chronos',
        'remote_name'     => 'origin',
        'url'             => 'git@github.com:personal-account/chronos.git',
        'previous_url'    => 'https://github.com/DevSquadTimeTracker/chronos.git',
        'occurred_at'     => '2026-10-14 13:21:44',
    ]));

    $item = memberGitRemoteEventsPayload($owner, $organization, $member)['data'][0];

    expect($item)->toBe([
        'id'             => $event->id,
        'action'         => 'changed',
        'actionLabel'    => 'Changed',
        'repositoryPath' => '/Users/ana/Projects/chronos',
        'repositoryName' => 'chronos',
        'remoteName'     => 'origin',
        'url'            => 'git@github.com:personal-account/chronos.git',
        'previousUrl'    => 'https://github.com/DevSquadTimeTracker/chronos.git',
        'occurredAt'     => '2026-10-14T13:21:44+00:00',
    ]);
});

test('an added git remote event has no previous url', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $organization->run(fn() => GitRemoteEvent::factory()->by($member)->create());

    expect(memberGitRemoteEventsPayload($owner, $organization, $member)['data'][0]['previousUrl'])->toBeNull();
});

test('the git remotes list is paginated', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $organization->run(fn() => GitRemoteEvent::factory()->by($member)->count(17)->create());

    $firstPage  = memberGitRemoteEventsPayload($owner, $organization, $member);
    $secondPage = memberGitRemoteEventsPayload($owner, $organization, $member, ['gitPage' => 2]);

    expect($firstPage['data'])->toHaveCount(15)
        ->and($firstPage['total'])->toBe(17)
        ->and($secondPage['data'])->toHaveCount(2);
});

test('an invalid git remotes page is rejected', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'gitPage' => 0]))
        ->assertSessionHasErrors('gitPage');
});

test('a deactivated member keeps their git remote history visible', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'member' => $member] = memberDetailSetup();

    $organization->run(fn() => GitRemoteEvent::factory()->by($member)->create());
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect(memberGitRemoteEventsPayload($owner, $organization, $member)['data'])->toHaveCount(1);
});

test('a user without ManageRoles cannot open the git remotes tab', function (): void {
    ['organization' => $organization, 'member' => $member] = memberDetailSetup();
    $viewer                                                = activeMemberOf($organization);

    actingAs($viewer)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id, 'tab' => 'git-remotes']))
        ->assertForbidden();
});

test('the members listing issues the same number of queries regardless of how many members are listed', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $addMembers = function (int $count) use ($organization): void {
        User::factory()->count($count)->create(['current_organization_id' => $organization->id])
            ->each(fn(User $member) => $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]));
    };

    $countQueries = function () use ($owner, $organization): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        actingAs($owner)->get(route('members.index', ['organization' => $organization->slug]))->assertOk();

        return count(DB::getQueryLog());
    };

    $addMembers(2);
    $countQueries();
    $queriesWithFewMembers = $countQueries();

    $addMembers(12);
    $countQueries();
    $queriesWithManyMembers = $countQueries();

    expect($queriesWithManyMembers)->toBe($queriesWithFewMembers);
});

test('a manager is only offered roles within the manager permissions for invites and self-join domains', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props    = $page->toArray()['props'];
            $expected = [DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER];

            expect(collect($props['invitableRoles'])->pluck('value')->all())->toBe($expected)
                ->and(collect($props['selfJoinRoles'])->pluck('value')->all())->toBe($expected);
        });
});
