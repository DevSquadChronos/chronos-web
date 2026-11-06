<?php

declare(strict_types = 1);

use App\Enums\CompanyDashboardWidget;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('the page carries the header context, team options and an export link, with every card deferred', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization('Acme')->create();
    $organization = $owner->currentOrganization;
    activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $organization->run(fn() => Role::factory()->create(['name' => 'Empty role', 'slug' => 'empty-role']));

    $response = actingAs($owner)->get(companyDashboardUrl($organization, ['role' => DefaultOrganizationRoles::MANAGER]))
        ->assertOk();

    expect(array_keys($response->viewData('page')['deferredProps']))->toEqualCanonicalizing(CompanyDashboardWidget::slots());

    $response
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('companyName', 'Acme')
            ->where('period', 'month')
            ->where('timezone', 'UTC')
            ->where('window.days', 5)
            ->where('filters.role', DefaultOrganizationRoles::MANAGER)
            ->where('roles', [
                ['slug' => DefaultOrganizationRoles::OWNER, 'name' => 'Owner'],
                ['slug' => DefaultOrganizationRoles::MANAGER, 'name' => 'Product Manager'],
            ])
            ->where('exportHref', companyDashboardExportUrl($organization, ['role' => DefaultOrganizationRoles::MANAGER]))
            ->missing('kpis'));
});

test('a team that does not belong to the workspace is rejected', function () {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create()->currentOrganization;
    $other->run(fn() => Role::factory()->create(['name' => 'Elsewhere', 'slug' => 'elsewhere']));

    actingAs($owner)->get(companyDashboardUrl($owner->currentOrganization, ['role' => 'elsewhere']))
        ->assertSessionHasErrors('role');
});
