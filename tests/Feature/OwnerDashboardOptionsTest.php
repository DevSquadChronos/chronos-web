<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an owner is offered the company and admin dashboards only', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(adminDashboardUrl($owner->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('can.organization.viewCompanyInsights', true)
            ->where('can.organization.viewAdminDashboard', true)
            ->where('can.organization.viewTeamDashboard', false)
            ->where('can.organization.viewUserDashboard', false));
});

test('a workspace admin is still sent back to the admin dashboard from the team and user dashboards', function (string $routeName): void {
    $admin = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();

    actingAs($admin)
        ->get(route($routeName, ['organization' => $admin->currentOrganization->slug]))
        ->assertRedirect(adminDashboardUrl($admin->currentOrganization));
})->with([
    'team' => ['dashboard.team'],
    'user' => ['dashboard.index'],
]);

test('an owner of another organization cannot open this organization team dashboard', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $stranger = User::factory()->withOrganization()->create();

    actingAs($stranger)
        ->get(teamDashboardUrl($owner->currentOrganization))
        ->assertNotFound();
});
