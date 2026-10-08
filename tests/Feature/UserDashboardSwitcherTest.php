<?php

declare(strict_types = 1);

use App\Enums\DashboardScope;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('owners, admins and managers can switch to the team dashboard, members cannot', function (string $role, bool $canViewTeam) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('canViewTeamDashboard', $canViewTeam));
})->with([
    'owner'       => [DefaultOrganizationRoles::OWNER, true],
    'admin'       => [DefaultOrganizationRoles::ADMIN, true],
    'manager'     => [DefaultOrganizationRoles::MANAGER, true],
    'member'      => [DefaultOrganizationRoles::MEMBER, false],
    'custom role' => [DefaultOrganizationRoles::CUSTOM, false],
]);

test('the team dashboard keeps its organization scope for an owner', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.team', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard')
            ->where('scope', DashboardScope::Organization->value));
});
