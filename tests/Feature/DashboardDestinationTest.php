<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @param array<int, OrganizationPermission> $revoked */
function workspaceAdminWithout(Organization $organization, array $revoked): User
{
    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    foreach ($revoked as $permission) {
        overrideOrganizationPermission($organization, $admin, $permission, granted: false);
    }

    return $admin;
}

test('a refused dashboard sends the viewer to the first dashboard they can open, user then team then admin', function (string $requested, array $revoked, string $expected) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = workspaceAdminWithout($organization, $revoked);

    $urls = [
        'user'  => userDashboardUrl($organization),
        'team'  => teamDashboardUrl($organization),
        'admin' => adminDashboardUrl($organization),
    ];

    actingAs($admin)
        ->get($urls[$requested])
        ->assertRedirect($urls[$expected]);
})->with([
    'user refused, team allowed'         => ['user', [OrganizationPermission::ViewUserDashboard], 'team'],
    'user and team refused'              => ['user', [OrganizationPermission::ViewUserDashboard, OrganizationPermission::ViewTeamDashboard], 'admin'],
    'team refused'                       => ['team', [OrganizationPermission::ViewTeamDashboard], 'user'],
    'team and user refused'              => ['team', [OrganizationPermission::ViewTeamDashboard, OrganizationPermission::ViewUserDashboard], 'admin'],
    'admin refused'                      => ['admin', [OrganizationPermission::ViewAdminDashboard], 'user'],
    'admin and user refused, user kept'  => ['admin', [OrganizationPermission::ViewAdminDashboard, OrganizationPermission::ViewUserDashboard], 'user'],
    'every dashboard refused, user kept' => ['admin', [OrganizationPermission::ViewUserDashboard, OrganizationPermission::ViewTeamDashboard, OrganizationPermission::ViewAdminDashboard], 'user'],
]);

test('signing in without the user dashboard lands on the team dashboard', function () {
    $owner = User::factory()->withOrganization()->create();
    $admin = workspaceAdminWithout($owner->currentOrganization, [OrganizationPermission::ViewUserDashboard]);

    $admin->update(['current_organization_id' => $owner->currentOrganization->id]);

    actingAs($admin)
        ->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/team'));
});

test('no default role is ever refused a dashboard page it reaches from the app', function (string $role) {
    $user         = User::factory()->withOrganization(role: $role)->create();
    $organization = $user->currentOrganization;

    foreach ([userDashboardUrl($organization), teamDashboardUrl($organization), adminDashboardUrl($organization)] as $url) {
        actingAs($user)
            ->followingRedirects()
            ->get($url)
            ->assertOk();
    }
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
    DefaultOrganizationRoles::MEMBER,
    DefaultOrganizationRoles::CUSTOM,
]);
