<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('owner can update, delete, invite, change roles, and remove members', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    expect($owner->can('update', $organization))->toBeTrue()
        ->and($owner->can('delete', $organization))->toBeTrue()
        ->and($owner->can('inviteMember', $organization))->toBeTrue()
        ->and($owner->can('updateMemberRole', $organization))->toBeTrue()
        ->and($owner->can('removeMember', $organization))->toBeTrue();
});

test('admin can update and manage members and roles but cannot delete the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    expect($admin->can('update', $organization))->toBeTrue()
        ->and($admin->can('delete', $organization))->toBeFalse()
        ->and($admin->can('inviteMember', $organization))->toBeTrue()
        ->and($admin->can('updateMemberRole', $organization))->toBeTrue()
        ->and($admin->can('removeMember', $organization))->toBeTrue();
});

test('manager can only manage members, not the organization or roles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    expect($manager->can('update', $organization))->toBeFalse()
        ->and($manager->can('delete', $organization))->toBeFalse()
        ->and($manager->can('inviteMember', $organization))->toBeTrue()
        ->and($manager->can('updateMemberRole', $organization))->toBeFalse()
        ->and($manager->can('removeMember', $organization))->toBeTrue();
});

test('member has no management permissions', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($member->can('update', $organization))->toBeFalse()
        ->and($member->can('delete', $organization))->toBeFalse()
        ->and($member->can('inviteMember', $organization))->toBeFalse()
        ->and($member->can('updateMemberRole', $organization))->toBeFalse()
        ->and($member->can('removeMember', $organization))->toBeFalse();
});

test('a non-member has no organization permissions', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->create();

    expect($stranger->can('update', $organization))->toBeFalse()
        ->and($stranger->can('delete', $organization))->toBeFalse()
        ->and($stranger->can('inviteMember', $organization))->toBeFalse()
        ->and($stranger->can('updateMemberRole', $organization))->toBeFalse()
        ->and($stranger->can('removeMember', $organization))->toBeFalse();
});
