<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;

test('a newly created organization has the three default roles seeded in its tenant database', function () {
    $organization = Organization::factory()->create();

    $roles = $organization->run(fn() => Role::with('rolePermissions')->get()->keyBy('slug'));

    expect($roles)->toHaveCount(3);
    expect($roles->has(['admin', 'manager', 'member']))->toBeTrue();

    expect($roles['admin']->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue();
    expect($roles['admin']->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue();
    expect($roles['admin']->hasPermission(OrganizationPermission::ManageRoles))->toBeTrue();
    expect($roles['admin']->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();

    expect($roles['manager']->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue();
    expect($roles['manager']->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse();
    expect($roles['manager']->hasPermission(OrganizationPermission::ManageRoles))->toBeFalse();
    expect($roles['manager']->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();

    foreach (OrganizationPermission::cases() as $permission) {
        expect($roles['member']->hasPermission($permission))->toBeFalse();
    }
});
