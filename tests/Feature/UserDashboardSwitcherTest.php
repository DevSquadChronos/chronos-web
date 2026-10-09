<?php

declare(strict_types = 1);

use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('owners, admins and managers can switch to the team dashboard, members cannot', function (string $role, bool $canViewTeam) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamDashboard', $canViewTeam));
})->with([
    'owner'       => [DefaultOrganizationRoles::OWNER, true],
    'admin'       => [DefaultOrganizationRoles::ADMIN, true],
    'manager'     => [DefaultOrganizationRoles::MANAGER, true],
    'member'      => [DefaultOrganizationRoles::MEMBER, false],
    'custom role' => [DefaultOrganizationRoles::CUSTOM, false],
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

test('the team dashboard renders for every role that can switch to it', function (string $role, DashboardScope $scope) {
    $user = User::factory()->withOrganization(role: $role)->create();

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
