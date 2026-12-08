<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;

test('a tenant role reports the permissions it was given', function (): void {
    $organization = Organization::factory()->create();

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Editor', 'slug' => 'editor']);

        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageMembers->value]);

        return Role::with('rolePermissions')->find($role->id);
    });

    expect($role->label())->toBe('Editor')
        ->and($role->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($role->hasPermission(OrganizationPermission::ManageRoles))->toBeFalse();
});

test('a role with no permissions has none', function (): void {
    $organization = Organization::factory()->create();

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Viewer', 'slug' => 'viewer']);

        return Role::with('rolePermissions')->find($role->id);
    });

    foreach (OrganizationPermission::cases() as $permission) {
        expect($role->hasPermission($permission))->toBeFalse();
    }
});

test('a factory role named like a built-in role gets a slug of its own', function (string $name): void {
    $organization = Organization::factory()->create();

    $role = $organization->run(fn(): Role => Role::factory()->create(['name' => $name]));

    expect($role->slug)->not->toBeIn(App\Support\DefaultOrganizationRoles::builtIn());
})->with(['Manager', 'Admin', 'Member']);
