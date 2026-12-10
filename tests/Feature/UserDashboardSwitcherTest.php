<?php

declare(strict_types = 1);

use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('managers can switch to the team dashboard, members cannot', function (string $role, bool $canViewTeam): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamDashboard', $canViewTeam));
})->with([
    'manager' => [DefaultOrganizationRoles::MANAGER, true],
    'member'  => [DefaultOrganizationRoles::MEMBER, false],
]);

test('every default role but the developer gets the company, team and user dashboards to switch between', function (string $role, bool $canViewAll): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('can.organization.viewCompanyInsights', $canViewAll)
            ->where('can.organization.viewTeamDashboard', $canViewAll)
            ->where('can.organization.viewUserDashboard', true));
})->with([
    'owner'     => [DefaultOrganizationRoles::OWNER, true],
    'admin'     => [DefaultOrganizationRoles::ADMIN, true],
    'manager'   => [DefaultOrganizationRoles::MANAGER, true],
    'developer' => [DefaultOrganizationRoles::MEMBER, false],
]);

test('the switcher follows the team dashboard permission rather than the role', function (): void {
    $member = User::factory()
        ->withOrganization(role: DefaultOrganizationRoles::MEMBER)
        ->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)
        ->create();

    actingAs($member)
        ->get(userDashboardUrl($member->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamDashboard', true));
});

test('the team dashboard scope follows the role of whoever may open it', function (string $role, DashboardScope $scope): void {
    $user = User::factory()->withOrganization(role: $role)->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/team')
            ->where('scope', $scope->value));
})->with([
    'manager' => [DefaultOrganizationRoles::MANAGER, DashboardScope::Projects],
]);

test('a member who types the team dashboard url is sent back to their user dashboard', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertRedirect(userDashboardUrl($user->currentOrganization));
});
