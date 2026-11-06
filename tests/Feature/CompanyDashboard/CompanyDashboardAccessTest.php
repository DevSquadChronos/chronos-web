<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('only the owner opens the company dashboard and its export', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->get(companyDashboardUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('can.organization.viewCompanyInsights', true));

    actingAs($owner)->get(companyDashboardExportUrl($organization))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});

test('other roles are sent to the dashboard they may open, without company data', function (string $role, string $expectedRoute) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    $expected = route($expectedRoute, ['organization' => $organization->slug]);

    actingAs($viewer)->get(companyDashboardUrl($organization))->assertRedirect($expected);
    actingAs($viewer)->get(companyDashboardExportUrl($organization))->assertRedirect($expected);

    actingAs($viewer)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewCompanyInsights', false));
})->with([
    'admin'   => [DefaultOrganizationRoles::ADMIN, 'dashboard.admin'],
    'manager' => [DefaultOrganizationRoles::MANAGER, 'dashboard.index'],
    'member'  => [DefaultOrganizationRoles::MEMBER, 'dashboard.index'],
]);

test('owning one workspace does not open another workspace company dashboard', function () {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $other->users()->attach($owner, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($owner)->get(companyDashboardUrl($other))
        ->assertRedirect(adminDashboardUrl($other));
});
