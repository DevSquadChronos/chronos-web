<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Jobs\RefreshRolePermissionsJob;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

test('a user with ManageRoles can create a custom role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [OrganizationPermission::ManageProjects->value],
        ])
        ->assertRedirect();

    $role = $organization->run(
        fn() => Role::query()->where('name', 'Team Lead')->firstOrFail()
    );

    expect($role->hasPermission(OrganizationPermission::ManageProjects))->toBeTrue();
});

test('a user without ManageRoles cannot create a custom role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [OrganizationPermission::ManageProjects->value],
        ])
        ->assertForbidden();

    $roleExists = $organization->run(
        fn() => Role::query()->where('name', 'Team Lead')->exists()
    );

    expect($roleExists)->toBeFalse();
});

test('a user with ManageRoles can rename a non-owner role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'name' => 'Team Member',
        ])
        ->assertRedirect();

    $name = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->name
    );

    expect($name)->toBe('Team Member');
});

test('a user without ManageRoles cannot rename a role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'name' => 'Team Member',
        ])
        ->assertForbidden();
});

test('the owner role cannot be renamed even by a user with ManageRoles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $ownerRole = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail()
    );

    actingAs($admin)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $ownerRole->id,
        ]), [
            'name' => 'Renamed Owner',
        ])
        ->assertForbidden();
});

test('a user with ManageRoles can grant a permission to a non-owner role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => true,
        ])
        ->assertRedirect();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ManageProjects)
    );

    expect($hasPermission)->toBeTrue();
});

test('a user with ManageRoles can revoke a permission from a non-owner role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MANAGER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => false,
        ])
        ->assertRedirect();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ManageMembers)
    );

    expect($hasPermission)->toBeFalse();
});

test('granting a permission dispatches a job to refresh cached permissions for members with that role', function () {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => true,
        ])
        ->assertRedirect();

    Queue::assertPushed(
        fn(RefreshRolePermissionsJob $job) => $job->organization->is($organization) && $job->roleSlug === $role->slug
    );
});

test('a user without ManageRoles cannot update role permissions', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => true,
        ])
        ->assertForbidden();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ManageProjects)
    );

    expect($hasPermission)->toBeFalse();
});

test('the owner role permissions cannot be changed even by a user with ManageRoles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    $ownerRole = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail()
    );

    actingAs($admin)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $ownerRole->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => false,
        ])
        ->assertForbidden();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($ownerRole->id)->hasPermission(OrganizationPermission::ManageProjects)
    );

    expect($hasPermission)->toBeTrue();
});
