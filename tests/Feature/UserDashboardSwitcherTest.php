<?php

declare(strict_types = 1);

use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('managers can switch to the team dashboard, members cannot', function (string $role, bool $canViewTeam) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamDashboard', $canViewTeam));
})->with([
    'manager'     => [DefaultOrganizationRoles::MANAGER, true],
    'member'      => [DefaultOrganizationRoles::MEMBER, false],
    'custom role' => [DefaultOrganizationRoles::CUSTOM, false],
]);

test('owners and workspace admins get neither the user nor the team dashboard to switch between', function (string $role) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(adminDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('can.organization.viewAdminDashboard', true)
            ->where('can.organization.viewUserDashboard', false)
            ->where('can.organization.viewTeamDashboard', false));
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
]);

test('the switcher follows the team dashboard permission rather than the role', function () {
    $member = User::factory()
        ->withOrganization(role: DefaultOrganizationRoles::MEMBER)
        ->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)
        ->create();

    actingAs($member)
        ->get(userDashboardUrl($member->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamDashboard', true));
});

test('the team dashboard scope follows the role of whoever may open it', function (string $role, DashboardScope $scope) {
    $user = User::factory()->withOrganization(role: $role)->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/team')
            ->where('scope', $scope->value));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, DashboardScope::Organization],
    'admin'   => [DefaultOrganizationRoles::ADMIN, DashboardScope::Organization],
    'manager' => [DefaultOrganizationRoles::MANAGER, DashboardScope::Projects],
]);

test('a member who types the team dashboard url is sent back to their user dashboard', function () {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertRedirect(userDashboardUrl($user->currentOrganization));
});
