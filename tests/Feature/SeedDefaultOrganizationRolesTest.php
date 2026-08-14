<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

test('a newly created organization has the three default roles seeded in its tenant database', function () {
    $organization = Organization::factory()->create();

    $roles = $organization->run(fn() => Role::with('rolePermissions')->get()->keyBy('slug'));

    expect($roles)->toHaveCount(3)
        ->and($roles->has([
            DefaultOrganizationRoles::ADMIN,
            DefaultOrganizationRoles::MANAGER,
            DefaultOrganizationRoles::MEMBER,
        ]))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageRoles))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageRoles))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();

    foreach (OrganizationPermission::cases() as $permission) {
        expect($roles[DefaultOrganizationRoles::MEMBER]->hasPermission($permission))->toBeFalse();
    }
});
