<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('an owner can change a member role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->from(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]));

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    expect($membership->role)->toBe(DefaultOrganizationRoles::MANAGER);
});

test('an owner can promote a member to owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->from(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::OWNER,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]));

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    expect($membership->role)->toBe(DefaultOrganizationRoles::OWNER);
});

test('a non-owner with ManageRoles can promote a member to owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::OWNER,
        ])
        ->assertSessionHasNoErrors();

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    expect($membership->role)->toBe(DefaultOrganizationRoles::OWNER);
});

test('a role update is rejected for an unknown role slug', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => 'not-a-real-role',
        ])
        ->assertSessionHasErrors(['role']);
});

test('a user with ManageRoles can change the role of a current Owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $secondOwner = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($secondOwner, ['role' => DefaultOrganizationRoles::OWNER]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors();

    $ownerMembership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->first();

    expect($ownerMembership->role)->toBe(DefaultOrganizationRoles::MANAGER);
});

test('demoting the organization\'s only Owner is rejected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasErrors(['role']);

    $ownerMembership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->first();

    expect($ownerMembership->role)->toBe(DefaultOrganizationRoles::OWNER);
});

test('demoting one of two Owners succeeds', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $secondOwner = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($secondOwner, ['role' => DefaultOrganizationRoles::OWNER]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors();

    $ownerMembership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->first();

    expect($ownerMembership->role)->toBe(DefaultOrganizationRoles::MANAGER);
});

test('a user without ManageRoles cannot change a member role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($manager)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::ADMIN,
        ])
        ->assertForbidden();
});

test('an admin cannot change their own role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $admin->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertForbidden();
});
