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
