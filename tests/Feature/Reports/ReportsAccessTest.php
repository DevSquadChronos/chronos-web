<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('owners, workspace admins and product managers open reports', function (string $role): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(reportsUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('reports/index')
            ->where('scope', $role === DefaultOrganizationRoles::MANAGER ? 'projects' : 'organization'));
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
]);

test('a developer is refused and receives no report data', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)
        ->get(reportsUrl($organization))
        ->assertForbidden()
        ->assertDontSee('Olivia Owner');
});

test('a custom role is refused even when it holds the dashboard permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard, OrganizationPermission::ViewAdminDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    actingAs(activeMemberOf($organization, $role->slug))
        ->get(reportsUrl($organization))
        ->assertForbidden();
});

test('a guest is sent to the login page', function (): void {
    $owner = User::factory()->withOrganization()->create();

    get(reportsUrl($owner->currentOrganization))->assertRedirect(route('login'));
});

test('an invalid period or tab is rejected', function (string $key): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->from(reportsUrl($user->currentOrganization))
        ->get(reportsUrl($user->currentOrganization, [$key => 'nonsense']))
        ->assertSessionHasErrors($key);
})->with(['period', 'tab']);
