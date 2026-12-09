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

test('a refused dashboard sends the viewer to the dashboard they can open, company first, then team, user', function (string $requested, array $dashboards, string $expected): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = viewerWithDashboards($organization, $dashboards);

    $urls = [
        'user'    => userDashboardUrl($organization),
        'team'    => teamDashboardUrl($organization),
        'company' => companyDashboardUrl($organization),
    ];

    actingAs($viewer)
        ->get($urls[$requested])
        ->assertRedirect($urls[$expected]);
})->with([
    'team refused, user allowed'           => ['team', [OrganizationPermission::ViewUserDashboard], 'user'],
    'team refused, nothing granted'        => ['team', [], 'user'],
    'company refused, user and team given' => ['company', [OrganizationPermission::ViewUserDashboard, OrganizationPermission::ViewTeamDashboard], 'team'],
    'company refused, only team granted'   => ['company', [OrganizationPermission::ViewTeamDashboard], 'team'],
    'company refused, nothing granted'     => ['company', [], 'user'],
]);

test('each default role lands on its own dashboard after signing in', function (string $role, string $component): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component($component));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, 'dashboard/company'],
    'admin'   => [DefaultOrganizationRoles::ADMIN, 'dashboard/company'],
    'manager' => [DefaultOrganizationRoles::MANAGER, 'dashboard/company'],
    'member'  => [DefaultOrganizationRoles::MEMBER, 'dashboard/user'],
]);

test('no default role is ever refused a dashboard page it reaches from the app', function (string $role): void {
    $user         = User::factory()->withOrganization(role: $role)->create();
    $organization = $user->currentOrganization;

    foreach ([userDashboardUrl($organization), teamDashboardUrl($organization), companyDashboardUrl($organization)] as $url) {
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
]);

test('the former admin dashboard address sends each default role to a dashboard it can open', function (string $role, string $destination): void {
    $user         = User::factory()->withOrganization(role: $role)->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->get("/{$organization->slug}/dashboard/admin")
        ->assertRedirect(route($destination, ['organization' => $organization->slug]));
})->with([
    'owner'     => [DefaultOrganizationRoles::OWNER, 'dashboard.company'],
    'admin'     => [DefaultOrganizationRoles::ADMIN, 'dashboard.company'],
    'manager'   => [DefaultOrganizationRoles::MANAGER, 'dashboard.company'],
    'developer' => [DefaultOrganizationRoles::MEMBER, 'dashboard.index'],
]);
