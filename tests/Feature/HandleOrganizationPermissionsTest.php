<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('organizationRole returns the owner enum for an owner', function () {
    $owner = User::factory()->withOrganization()->create();

    expect($owner->organizationRole($owner->currentOrganization))->toBe(OrganizationRole::Owner);
});

test('organizationRole returns the tenant role for a non-owner member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => 'manager']);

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
    $organization->users()->attach($manager, ['role' => 'manager']);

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
    $organization->users()->attach($manager, ['role' => 'manager']);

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

test('isOwnerOf still reflects the owner pivot role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => 'member']);

    expect($owner->isOwnerOf($organization))->toBeTrue();
    expect($member->isOwnerOf($organization))->toBeFalse();
});

test('organizationRole resolves the correct role when a user belongs to two organizations', function () {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $user = User::factory()->create();
    $organizationA->users()->attach($user, ['role' => 'manager']);
    $organizationB->users()->attach($user, ['role' => 'admin']);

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
