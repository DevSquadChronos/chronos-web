<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

test('a newly created organization has the default roles seeded for it', function () {
    $organization = Organization::factory()->create();

    $roles = $organization->run(fn() => Role::with('rolePermissions')->get()->keyBy('slug'));

    expect($roles)->toHaveCount(5)
        ->and($roles->has([
            DefaultOrganizationRoles::OWNER,
            DefaultOrganizationRoles::ADMIN,
            DefaultOrganizationRoles::MANAGER,
            DefaultOrganizationRoles::MEMBER,
            DefaultOrganizationRoles::CUSTOM,
        ]))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::OWNER]->rolePermissions)->toHaveCount(count(OrganizationPermission::cases()))
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageRoles))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageTeamTime))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::OWNER]->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageTeamTime))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageRoles))->toBeFalse();

    foreach (OrganizationPermission::cases() as $permission) {
        expect($roles[DefaultOrganizationRoles::MEMBER]->hasPermission($permission))->toBeFalse();
        expect($roles[DefaultOrganizationRoles::CUSTOM]->hasPermission($permission))->toBeFalse();
    }
});

test('every organization gets its own copy of the default roles', function () {
    $first  = Organization::factory()->create();
    $second = Organization::factory()->create();

    expect($first->roles()->count())->toBe(5)
        ->and($second->roles()->count())->toBe(5)
        ->and($first->roles()->pluck('id')->intersect($second->roles()->pluck('id')))->toBeEmpty()
        ->and($first->roleIdFor(DefaultOrganizationRoles::OWNER))->not->toBe($second->roleIdFor(DefaultOrganizationRoles::OWNER));
});
