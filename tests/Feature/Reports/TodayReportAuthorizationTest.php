<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

use function Pest\Laravel\get;

use Tests\Support\TodayReport;

test('the owner opens the today tab', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(TodayReport::url($owner->currentOrganization))
        ->assertOk()
        ->assertInertia(fn($page) => $page->component('reports/index')->where('tab', 'today'));
});

test('admins and managers open the today tab', function (string $role): void {
    $owner  = User::factory()->withOrganization()->create();
    $viewer = activeMemberOf($owner->currentOrganization, $role);

    actingAs($viewer)
        ->get(TodayReport::url($owner->currentOrganization))
        ->assertOk();
})->with([
    'admin'   => DefaultOrganizationRoles::ADMIN,
    'manager' => DefaultOrganizationRoles::MANAGER,
]);

test('a member is forbidden', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $viewer = activeMemberOf($owner->currentOrganization, DefaultOrganizationRoles::MEMBER);

    actingAs($viewer)
        ->get(TodayReport::url($owner->currentOrganization))
        ->assertForbidden();
});

test('a user outside the organization gets a 404', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $outside = User::factory()->withOrganization()->create();

    actingAs($outside)
        ->get(TodayReport::url($owner->currentOrganization))
        ->assertNotFound();
});

test('a guest is sent to the login page', function (): void {
    $owner = User::factory()->withOrganization()->create();

    get(TodayReport::url($owner->currentOrganization))->assertRedirect();
});

test('the today rows are only loaded on the today tab', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('reports.index', ['organization' => $owner->currentOrganization->slug, 'tab' => 'overview']))
        ->assertOk()
        ->assertInertia(fn($page) => $page->missing('today'));
});
