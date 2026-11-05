<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;

test('organization permission cases have expected string values', function () {
    expect(OrganizationPermission::ManageOrganization->value)->toBe('manage organization');
    expect(OrganizationPermission::ManageMembers->value)->toBe('manage members');
    expect(OrganizationPermission::ManageRoles->value)->toBe('manage roles');
    expect(OrganizationPermission::ManageProjects->value)->toBe('manage projects');
    expect(OrganizationPermission::ManageAlerts->value)->toBe('manage alerts');
    expect(OrganizationPermission::ManageTeamTime->value)->toBe('manage team time');
    expect(OrganizationPermission::ViewTeamScreencasts->value)->toBe('view team screencasts');
    expect(OrganizationPermission::ViewAdminDashboard->value)->toBe('view admin dashboard');
    expect(OrganizationPermission::ViewTeamDashboard->value)->toBe('view team dashboard');
    expect(OrganizationPermission::ViewUserDashboard->value)->toBe('view user dashboard');
});

test('every permission carries a label and a description', function () {
    foreach (OrganizationPermission::cases() as $permission) {
        expect($permission->label())->not->toBeEmpty()
            ->and($permission->description())->not->toBeEmpty();
    }
});

test('delete organization is no longer a valid permission value', function () {
    expect(OrganizationPermission::tryFrom('delete organization'))->toBeNull();
});
