<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

test('a newly created organization has the default roles seeded for it', function (): void {
    $organization = Organization::factory()->create();

    $roles = $organization->run(fn() => Role::with('rolePermissions')->get()->keyBy('slug'));

    expect($roles)->toHaveCount(4)
        ->and($roles->has([
            DefaultOrganizationRoles::OWNER,
            DefaultOrganizationRoles::ADMIN,
            DefaultOrganizationRoles::MANAGER,
            DefaultOrganizationRoles::MEMBER,
        ]))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::OWNER]->rolePermissions)->toHaveCount(count(OrganizationPermission::cases()) - 2)
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageRoles))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageTeamTime))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::OWNER]->hasPermission(OrganizationPermission::ApproveTimeOff))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ApproveTimeOff))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ApproveTimeOff))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::OWNER]->hasPermission(OrganizationPermission::ManageAlerts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ManageAlerts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageAlerts))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::OWNER]->hasPermission(OrganizationPermission::ViewSecurityEvents))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ViewSecurityEvents))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ViewSecurityEvents))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::OWNER]->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageTeamTime))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::ManageRoles))->toBeFalse()
        ->and($roles[DefaultOrganizationRoles::OWNER]->hasPermission(OrganizationPermission::DeactivateMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::ADMIN]->hasPermission(OrganizationPermission::DeactivateMembers))->toBeTrue()
        ->and($roles[DefaultOrganizationRoles::MANAGER]->hasPermission(OrganizationPermission::DeactivateMembers))->toBeFalse();

    foreach (OrganizationPermission::cases() as $permission) {
        expect($roles[DefaultOrganizationRoles::MEMBER]->hasPermission($permission))->toBe($permission === OrganizationPermission::ViewUserDashboard);
    }
});

test('each default role is granted the dashboards it can view', function (string $slug, bool $admin, bool $team, bool $user): void {
    $organization = Organization::factory()->create();

    $role = $organization->run(fn() => Role::with('rolePermissions')->where('slug', $slug)->firstOrFail());

    expect($role->hasPermission(OrganizationPermission::ViewAdminDashboard))->toBe($admin)
        ->and($role->hasPermission(OrganizationPermission::ViewTeamDashboard))->toBe($team)
        ->and($role->hasPermission(OrganizationPermission::ViewUserDashboard))->toBe($user);
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, true, false, false],
    'admin'   => [DefaultOrganizationRoles::ADMIN, true, false, false],
    'manager' => [DefaultOrganizationRoles::MANAGER, false, true, true],
    'member'  => [DefaultOrganizationRoles::MEMBER, false, false, true],
]);

test('every organization gets its own copy of the default roles', function (): void {
    $first  = Organization::factory()->create();
    $second = Organization::factory()->create();

    expect($first->roles()->count())->toBe(4)
        ->and($second->roles()->count())->toBe(4)
        ->and($first->roles()->pluck('id')->intersect($second->roles()->pluck('id')))->toBeEmpty()
        ->and($first->roleIdFor(DefaultOrganizationRoles::OWNER))->not->toBe($second->roleIdFor(DefaultOrganizationRoles::OWNER));
});
