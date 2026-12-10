<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

use function Pest\Laravel\get;

use Tests\Support\ActivityBaselineReport;

test('owners, workspace admins and product managers get the baseline rows', function (string $role): void {
    $viewer = User::factory()->withOrganization(role: $role)->create(['name' => 'Viewer']);

    expect(ActivityBaselineReport::rows($viewer))->toBeArray();
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
]);

test('a developer is refused while a custom role with view team dashboard opens the report', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    actingAs(activeMemberOf($organization))->get(ActivityBaselineReport::url($organization))->assertForbidden();
    actingAs(activeMemberOf($organization, $role->slug))->get(ActivityBaselineReport::url($organization))->assertOk();
});

test('a guest is sent to the login page', function (): void {
    $owner = User::factory()->withOrganization()->create();

    get(ActivityBaselineReport::url($owner->currentOrganization))->assertRedirect(route('login'));
});

test('the screencasts shortcuts follow who the viewer can open in Screencasts', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $admin                                               = reportsMember($organization, 'Ada Admin', DefaultOrganizationRoles::ADMIN);
    $member                                              = reportsMember($organization, 'Mia Lee');

    foreach ([$owner, $admin, $member] as $person) {
        trackActivity(baselineSession($organization, $person), '2026-10-19 09:00', 10, 70);
    }

    $rows = ActivityBaselineReport::rows($admin, ActivityBaselineReport::MONDAY, $organization);

    expect(ActivityBaselineReport::rowOf($rows, $member)['canViewScreencasts'])->toBeTrue()
        ->and(ActivityBaselineReport::rowOf($rows, $admin)['canViewScreencasts'])->toBeTrue()
        ->and(ActivityBaselineReport::rowOf($rows, $owner)['canViewScreencasts'])->toBeFalse();
});

test('without view team screencasts only the viewer\'s own row has the shortcuts', function (): void {
    ['organization' => $organization] = reportsOrganization();
    $admin                            = reportsMember($organization, 'Ada Admin', DefaultOrganizationRoles::ADMIN);
    $member                           = reportsMember($organization, 'Mia Lee');

    foreach ([$admin, $member] as $person) {
        trackActivity(baselineSession($organization, $person), '2026-10-19 09:00', 10, 70);
    }

    $organization->run(fn() => Role::query()
        ->where('slug', DefaultOrganizationRoles::ADMIN)
        ->sole()
        ->rolePermissions()
        ->where('permission', OrganizationPermission::ViewTeamScreencasts)
        ->delete());
    $admin->refresh()->refreshOrganizationPermissions($organization);

    $rows = ActivityBaselineReport::rows($admin, ActivityBaselineReport::MONDAY, $organization);

    expect(ActivityBaselineReport::rowOf($rows, $member)['canViewScreencasts'])->toBeFalse()
        ->and(ActivityBaselineReport::rowOf($rows, $admin)['canViewScreencasts'])->toBeTrue();
});
