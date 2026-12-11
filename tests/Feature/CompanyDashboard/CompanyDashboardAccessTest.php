<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('owners, workspace admins and product managers open the company dashboard', function (string $role): void {
    $viewer       = User::factory()->withOrganization(role: $role)->create();
    $organization = $viewer->currentOrganization;

    actingAs($viewer)->get(companyDashboardUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('can.organization.viewCompanyInsights', true));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER],
    'admin'   => [DefaultOrganizationRoles::ADMIN],
    'manager' => [DefaultOrganizationRoles::MANAGER],
]);

test('developers are sent to the dashboard they may open, without company data', function (string $role, string $expectedRoute): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    $expected = route($expectedRoute, ['organization' => $organization->slug]);

    actingAs($viewer)->get(companyDashboardUrl($organization))->assertRedirect($expected);

    actingAs($viewer)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewCompanyInsights', false));
})->with([
    'member' => [DefaultOrganizationRoles::MEMBER, 'dashboard.index'],
]);

test('owning one workspace does not open the company dashboard of a workspace where they are a developer', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $other->users()->attach($owner, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)->get(companyDashboardUrl($other))
        ->assertRedirect(userDashboardUrl($other));
});

test('a product manager in one workspace does not open the company dashboard of a workspace where they are a member', function (): void {
    $manager    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $other->users()->attach($manager, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($manager)->get(companyDashboardUrl($other))
        ->assertRedirect(userDashboardUrl($other));
});

test('developers asking for the security items are sent away without them', function (string $role, string $expectedRoute): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    $person = tap(activeMemberOf($organization))->update(['name' => 'Robert Grey']);

    $organization->run(fn() => SuspiciousActivityEvent::factory()->by($person)->externalDevice()->at(now()->subHour())->create());

    $version = actingAs($owner)->get(companyDashboardUrl($organization))->viewData('page')['version'];

    actingAs($viewer)
        ->get(companyDashboardUrl($organization), [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $version,
            'X-Inertia-Partial-Component' => 'dashboard/company',
            'X-Inertia-Partial-Data'      => 'securityItems',
        ])
        ->assertRedirect(route($expectedRoute, ['organization' => $organization->slug]))
        ->assertDontSee('Robert Grey');
})->with([
    'member' => [DefaultOrganizationRoles::MEMBER, 'dashboard.index'],
]);

test('a workspace admin or product manager whose role lost view team dashboard is sent to their own dashboard', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $viewer, OrganizationPermission::ViewTeamDashboard, false);

    actingAs($viewer)->get(companyDashboardUrl($organization))
        ->assertRedirect(userDashboardUrl($organization));
})->with([
    'workspace admin' => [DefaultOrganizationRoles::ADMIN],
    'product manager' => [DefaultOrganizationRoles::MANAGER],
]);

test('a custom role with view team dashboard opens the company dashboard scoped to the people it manages', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-06 23:59:00', 'UTC'));

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    $analyst  = activeMemberOf($organization, $role->slug);
    $managed  = activeMemberOf($organization);
    $stranger = activeMemberOf($organization);
    $analyst->update(['current_organization_id' => $organization->id]);

    [$alpha, $gamma] = $organization->run(fn(): array => [Project::factory()->create(), Project::factory()->create()]);
    attachToProject($organization, $alpha, $analyst);
    attachToProject($organization, $alpha, $managed);
    attachToProject($organization, $gamma, $stranger);

    userDashboardEntry($organization, $managed, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 3600, ['project_id' => $alpha->id]);
    userDashboardEntry($organization, $stranger, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 7200, ['project_id' => $gamma->id]);

    expect(companyDashboardSlot($analyst, 'kpis')['trackedSeconds'] ?? null)->toBe(3600);
});
