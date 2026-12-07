<?php

declare(strict_types = 1);

use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('owners and product managers open the company dashboard', function (string $role): void {
    $viewer       = User::factory()->withOrganization(role: $role)->create();
    $organization = $viewer->currentOrganization;

    actingAs($viewer)->get(companyDashboardUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('can.organization.viewCompanyInsights', true));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER],
    'manager' => [DefaultOrganizationRoles::MANAGER],
]);

test('other roles are sent to the dashboard they may open, without company data', function (string $role, string $expectedRoute): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    $expected = route($expectedRoute, ['organization' => $organization->slug]);

    actingAs($viewer)->get(companyDashboardUrl($organization))->assertRedirect($expected);

    actingAs($viewer)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewCompanyInsights', false));
})->with([
    'admin'   => [DefaultOrganizationRoles::ADMIN, 'dashboard.admin'],
    'manager' => [DefaultOrganizationRoles::MANAGER, 'dashboard.team'],
    'member'  => [DefaultOrganizationRoles::MEMBER, 'dashboard.index'],
]);

test('owning one workspace does not open another workspace company dashboard', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $other->users()->attach($owner, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($owner)->get(companyDashboardUrl($other))
        ->assertRedirect(adminDashboardUrl($other));
});

test('a product manager in one workspace does not open the company dashboard of a workspace where they are a member', function (): void {
    $manager    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $other->users()->attach($manager, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($manager)->get(companyDashboardUrl($other))
        ->assertRedirect(userDashboardUrl($other));
});

test('other roles asking for the security items are sent away without them', function (string $role, string $expectedRoute): void {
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
    'admin'   => [DefaultOrganizationRoles::ADMIN, 'dashboard.admin'],
    'manager' => [DefaultOrganizationRoles::MANAGER, 'dashboard.team'],
    'member'  => [DefaultOrganizationRoles::MEMBER, 'dashboard.index'],
]);
