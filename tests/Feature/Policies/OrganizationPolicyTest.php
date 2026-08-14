<?php

declare(strict_types = 1);

use App\Enums\OrganizationRole;
use App\Models\User;

test('owner can update, delete, invite, change roles, and remove members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    expect($owner->can('update', $organization))->toBeTrue();
    expect($owner->can('delete', $organization))->toBeTrue();
    expect($owner->can('inviteMember', $organization))->toBeTrue();
    expect($owner->can('updateMemberRole', $organization))->toBeTrue();
    expect($owner->can('removeMember', $organization))->toBeTrue();
});

test('admin can update and manage members and roles but cannot delete the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => OrganizationRole::Admin->value]);

    expect($admin->can('update', $organization))->toBeTrue();
    expect($admin->can('delete', $organization))->toBeFalse();
    expect($admin->can('inviteMember', $organization))->toBeTrue();
    expect($admin->can('updateMemberRole', $organization))->toBeTrue();
    expect($admin->can('removeMember', $organization))->toBeTrue();
});

test('manager can only manage members, not the organization or roles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => OrganizationRole::Manager->value]);

    expect($manager->can('update', $organization))->toBeFalse();
    expect($manager->can('delete', $organization))->toBeFalse();
    expect($manager->can('inviteMember', $organization))->toBeTrue();
    expect($manager->can('updateMemberRole', $organization))->toBeFalse();
    expect($manager->can('removeMember', $organization))->toBeTrue();
});

test('member has no management permissions', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => OrganizationRole::Member->value]);

    expect($member->can('update', $organization))->toBeFalse();
    expect($member->can('delete', $organization))->toBeFalse();
    expect($member->can('inviteMember', $organization))->toBeFalse();
    expect($member->can('updateMemberRole', $organization))->toBeFalse();
    expect($member->can('removeMember', $organization))->toBeFalse();
});

test('a non-member has no organization permissions', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->create();

    expect($stranger->can('update', $organization))->toBeFalse();
    expect($stranger->can('delete', $organization))->toBeFalse();
    expect($stranger->can('inviteMember', $organization))->toBeFalse();
    expect($stranger->can('updateMemberRole', $organization))->toBeFalse();
    expect($stranger->can('removeMember', $organization))->toBeFalse();
});
