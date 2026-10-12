<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @param array<int, OrganizationPermission> $dashboards */
function viewerWithDashboards(Organization $organization, array $dashboards): User
{
    $role = $organization->run(function () use ($dashboards) {
        $role = Role::factory()->create(['name' => 'Dashboard Viewer', 'slug' => 'dashboard-viewer']);

        foreach ($dashboards as $permission) {
            $role->rolePermissions()->create(['permission' => $permission->value]);
        }

        return $role;
    });

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor($role->slug)]);

    return $viewer;
}

test('a refused dashboard sends the viewer to the dashboard they can open, admin first, then user, then team', function (string $requested, array $dashboards, string $expected) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = viewerWithDashboards($organization, $dashboards);

    $urls = [
        'user'  => userDashboardUrl($organization),
        'team'  => teamDashboardUrl($organization),
        'admin' => adminDashboardUrl($organization),
    ];

    actingAs($viewer)
        ->get($urls[$requested])
        ->assertRedirect($urls[$expected]);
})->with([
    'user refused, admin allowed'          => ['user', [OrganizationPermission::ViewAdminDashboard], 'admin'],
    'team refused, admin allowed'          => ['team', [OrganizationPermission::ViewAdminDashboard], 'admin'],
    'user granted alongside admin'         => ['user', [OrganizationPermission::ViewUserDashboard, OrganizationPermission::ViewTeamDashboard, OrganizationPermission::ViewAdminDashboard], 'admin'],
    'team granted alongside admin'         => ['team', [OrganizationPermission::ViewUserDashboard, OrganizationPermission::ViewTeamDashboard, OrganizationPermission::ViewAdminDashboard], 'admin'],
    'team refused, user allowed'           => ['team', [OrganizationPermission::ViewUserDashboard], 'user'],
    'admin refused, user and team allowed' => ['admin', [OrganizationPermission::ViewUserDashboard, OrganizationPermission::ViewTeamDashboard], 'user'],
    'admin refused, only team granted'     => ['admin', [OrganizationPermission::ViewTeamDashboard], 'user'],
    'admin refused, nothing granted'       => ['admin', [], 'user'],
    'team refused, nothing granted'        => ['team', [], 'user'],
]);

test('a viewer who may open the admin dashboard lands on it even when other dashboards were granted', function () {
    $owner  = User::factory()->withOrganization()->create();
    $viewer = viewerWithDashboards($owner->currentOrganization, [
        OrganizationPermission::ViewUserDashboard,
        OrganizationPermission::ViewTeamDashboard,
        OrganizationPermission::ViewAdminDashboard,
    ]);

    actingAs($viewer)
        ->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/admin')
            ->where('can.organization.viewUserDashboard', false)
            ->where('can.organization.viewTeamDashboard', false));
});

test('each default role lands on its own dashboard after signing in', function (string $role, string $component) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component($component));
})->with([
    'owner'       => [DefaultOrganizationRoles::OWNER, 'dashboard/admin'],
    'admin'       => [DefaultOrganizationRoles::ADMIN, 'dashboard/admin'],
    'manager'     => [DefaultOrganizationRoles::MANAGER, 'dashboard/user'],
    'member'      => [DefaultOrganizationRoles::MEMBER, 'dashboard/user'],
    'custom role' => [DefaultOrganizationRoles::CUSTOM, 'dashboard/user'],
]);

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
