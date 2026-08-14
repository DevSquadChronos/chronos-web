<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

test('organizationRole returns the owner tenant role for an owner', function () {
    $owner = User::factory()->withOrganization()->create();

    $role = $owner->organizationRole($owner->currentOrganization);

    expect($role)->toBeInstanceOf(Role::class);
    expect($role->slug)->toBe(DefaultOrganizationRoles::OWNER);
});

test('organizationRole returns the tenant role for a non-owner member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MANAGER]);

    $role = $member->organizationRole($organization);

    expect($role)->toBeInstanceOf(Role::class);
    expect($role->label())->toBe('Manager');
});

test('organizationRole returns null for a non-member', function () {
    $organization = Organization::factory()->create();
    $stranger     = User::factory()->create();

    expect($stranger->organizationRole($organization))->toBeNull();
});

test('hasOrganizationPermission checks the mapped permissions for the member role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    expect($manager->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue();
    expect($manager->hasOrganizationPermission($organization, OrganizationPermission::DeleteOrganization))->toBeFalse();
});

test('hasOrganizationPermission is false for a non-member', function () {
    $organization = Organization::factory()->create();
    $stranger     = User::factory()->create();

    expect($stranger->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeFalse();
});

test('organizationRole memoizes the resolved role and issues no repeat queries', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    $queryCount = 0;
    DB::listen(function () use (&$queryCount) {
        $queryCount++;
    });

    $first = $manager->organizationRole($organization);

    expect($queryCount)->toBeGreaterThan(0);

    $queryCount = 0;
    $second     = $manager->organizationRole($organization);

    expect($queryCount)->toBe(0);
    expect($second)->toBe($first);
});

test('refreshOrganizationPermissions clears the memoized role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    $manager->organizationRole($organization);

    $queryCount = 0;
    DB::listen(function () use (&$queryCount) {
        $queryCount++;
    });

    $manager->refreshOrganizationPermissions($organization);

    $role = $manager->organizationRole($organization);

    expect($queryCount)->toBeGreaterThan(0);
    expect($role->label())->toBe('Manager');
});

test('isOwnerOf still reflects the owner pivot role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($owner->isOwnerOf($organization))->toBeTrue();
    expect($member->isOwnerOf($organization))->toBeFalse();
});

test('organizationRole resolves the correct role when a user belongs to two organizations', function () {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $user = User::factory()->create();
    $organizationA->users()->attach($user, ['role' => DefaultOrganizationRoles::MANAGER]);
    $organizationB->users()->attach($user, ['role' => DefaultOrganizationRoles::ADMIN]);

    $roleInA = $user->organizationRole($organizationA);
    $roleInB = $user->organizationRole($organizationB);

    expect($roleInA->label())->toBe('Manager');
    expect($roleInB->label())->toBe('Admin');
    expect($roleInA->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse();
    expect($roleInB->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue();
});

test('organizationRole returns null when the pivot role slug has no matching tenant row', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => 'a-deleted-role-slug']);

    expect($member->organizationRole($organization))->toBeNull();
    expect($member->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeFalse();
});
