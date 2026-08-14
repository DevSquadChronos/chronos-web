<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;

test('owner has every organization permission', function () {
    foreach (OrganizationPermission::cases() as $permission) {
        expect(OrganizationRole::Owner->hasPermission($permission))->toBeTrue();
    }
});

test('admin has every permission except deleting the organization', function () {
    expect(OrganizationRole::Admin->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue()
        ->and(OrganizationRole::Admin->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and(OrganizationRole::Admin->hasPermission(OrganizationPermission::ManageRoles))->toBeTrue()
        ->and(OrganizationRole::Admin->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();
});

test('manager can only manage members', function () {
    expect(OrganizationRole::Manager->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and(OrganizationRole::Manager->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse()
        ->and(OrganizationRole::Manager->hasPermission(OrganizationPermission::ManageRoles))->toBeFalse()
        ->and(OrganizationRole::Manager->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();
});

test('member has no management permissions', function () {
    foreach (OrganizationPermission::cases() as $permission) {
        expect(OrganizationRole::Member->hasPermission($permission))->toBeFalse();
    }
});

test('each role has a human-readable label', function () {
    expect(OrganizationRole::Owner->label())->toBe('Owner')
        ->and(OrganizationRole::Admin->label())->toBe('Admin')
        ->and(OrganizationRole::Manager->label())->toBe('Manager')
        ->and(OrganizationRole::Member->label())->toBe('Member');
});
