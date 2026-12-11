<?php

declare(strict_types = 1);

use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\Project;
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

test('a custom role with view team dashboard opens reports scoped to the people it manages', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $role = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    $analyst  = reportsMember($organization, 'Ana Analyst', $role->slug);
    $managed  = reportsMember($organization, 'Mia Managed');
    $stranger = reportsMember($organization, 'Sam Stranger');
    $analyst->update(['current_organization_id' => $organization->id]);
    attachToProject($organization, $project, $analyst);
    attachToProject($organization, $project, $managed);
    reportsTrack($organization, $managed, $project);
    reportsTrack($organization, $stranger, $organization->run(fn() => Project::factory()->create()));

    $props = reportsProps($analyst);

    expect($props['scope'])->toBe(DashboardScope::Projects)
        ->and(reportsOfferedPeople($props))->toContain('Mia Managed')
        ->and(reportsOfferedPeople($props))->not->toContain('Sam Stranger');
});

test('a workspace admin or product manager whose role lost view team dashboard is refused', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $viewer, OrganizationPermission::ViewTeamDashboard, false);

    actingAs($viewer)
        ->get(reportsUrl($organization))
        ->assertForbidden();
})->with([
    'workspace admin' => [DefaultOrganizationRoles::ADMIN],
    'product manager' => [DefaultOrganizationRoles::MANAGER],
]);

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
