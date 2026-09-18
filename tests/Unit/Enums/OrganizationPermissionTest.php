<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;

test('organization permission cases have expected string values', function () {
    expect(OrganizationPermission::ManageOrganization->value)->toBe('manage organization');
    expect(OrganizationPermission::ManageMembers->value)->toBe('manage members');
    expect(OrganizationPermission::ManageRoles->value)->toBe('manage roles');
    expect(OrganizationPermission::ManageProjects->value)->toBe('manage projects');
});

test('delete organization is no longer a valid permission value', function () {
    expect(OrganizationPermission::tryFrom('delete organization'))->toBeNull();
});
