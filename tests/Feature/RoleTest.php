<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;

test('a tenant role reports the permissions it was given', function () {
    $organization = Organization::factory()->create();

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Editor', 'slug' => 'editor']);

        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageMembers->value]);

        return Role::with('rolePermissions')->find($role->id);
    });

    expect($role->label())->toBe('Editor');
    expect($role->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue();
    expect($role->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();
});

test('a role with no permissions has none', function () {
    $organization = Organization::factory()->create();

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Viewer', 'slug' => 'viewer']);

        return Role::with('rolePermissions')->find($role->id);
    });

    foreach (OrganizationPermission::cases() as $permission) {
        expect($role->hasPermission($permission))->toBeFalse();
    }
});
