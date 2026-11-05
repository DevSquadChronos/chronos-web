<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

use function Pest\Laravel\get;

use Tests\Support\ActivityBaselineReport;

test('owners, workspace admins and product managers get the baseline rows', function (string $role) {
    $viewer = User::factory()->withOrganization(role: $role)->create(['name' => 'Viewer']);

    expect(ActivityBaselineReport::rows($viewer))->toBeArray();
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
]);

test('a developer and a custom role are refused', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    actingAs(activeMemberOf($organization))->get(ActivityBaselineReport::url($organization))->assertForbidden();
    actingAs(activeMemberOf($organization, $role->slug))->get(ActivityBaselineReport::url($organization))->assertForbidden();
});

test('a guest is sent to the login page', function () {
    $owner = User::factory()->withOrganization()->create();

    get(ActivityBaselineReport::url($owner->currentOrganization))->assertRedirect(route('login'));
});
