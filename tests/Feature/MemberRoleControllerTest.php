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
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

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

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER);
});

test('an owner cannot promote a member to owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::OWNER,
        ])
        ->assertSessionHasErrors(['role']);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER);
});

test('a non-owner with ManageRoles cannot promote a member to owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::OWNER,
        ])
        ->assertSessionHasErrors(['role']);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER);
});

test('a role update is rejected for an unknown role slug', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => 'not-a-real-role',
        ])
        ->assertSessionHasErrors(['role']);
});

test('a member cannot be manually assigned the internal Custom Role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'role' => DefaultOrganizationRoles::CUSTOM,
        ])
        ->assertSessionHasErrors(['role']);
});

test('a role update cannot target an Owner membership', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertForbidden();

    $ownerMembership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->first();

    expect($ownerMembership->roleSlug())->toBe(DefaultOrganizationRoles::OWNER);
});

test('a user without ManageRoles cannot change a member role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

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
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $admin->id]), [
            'role' => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertForbidden();
});
