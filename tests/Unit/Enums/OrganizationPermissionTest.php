<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;

test('organization permission cases have expected string values', function (): void {
    expect(OrganizationPermission::ManageOrganization->value)->toBe('manage organization')
        ->and(OrganizationPermission::ManageMembers->value)->toBe('manage members')
        ->and(OrganizationPermission::DeactivateMembers->value)->toBe('deactivate members')
        ->and(OrganizationPermission::ManageRoles->value)->toBe('manage roles')
        ->and(OrganizationPermission::ManageProjects->value)->toBe('manage projects')
        ->and(OrganizationPermission::ManageAlerts->value)->toBe('manage alerts')
        ->and(OrganizationPermission::ManageTeamTime->value)->toBe('manage team time')
        ->and(OrganizationPermission::ApproveTimeOff->value)->toBe('approve time off')
        ->and(OrganizationPermission::ViewTeamScreencasts->value)->toBe('view team screencasts')
        ->and(OrganizationPermission::ViewAdminDashboard->value)->toBe('view admin dashboard')
        ->and(OrganizationPermission::ViewTeamDashboard->value)->toBe('view team dashboard')
        ->and(OrganizationPermission::ViewUserDashboard->value)->toBe('view user dashboard')
        ->and(OrganizationPermission::ViewSecurityEvents->value)->toBe('view security events');
});

test('every permission carries a label and a description', function (): void {
    foreach (OrganizationPermission::cases() as $permission) {
        expect($permission->label())->not->toBeEmpty()
            ->and($permission->description())->not->toBeEmpty();
    }
});

test('delete organization is no longer a valid permission value', function (): void {
    expect(OrganizationPermission::tryFrom('delete organization'))->toBeNull();
});
