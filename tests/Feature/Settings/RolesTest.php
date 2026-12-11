<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a user with ManageRoles can view the roles page', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('roles')
                ->has('permissions', count(OrganizationPermission::cases()))
                ->where(
                    'permissions',
                    fn($permissions) => collect($permissions)->contains([
                        'key'         => 'deactivate members',
                        'label'       => 'Deactivate members',
                        'description' => 'Deactivate and reactivate members',
                    ])
                )
                ->has('roles', 4)
        );
});

test('roles are ordered owner, admin, manager, member, then custom roles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => 'team-lead'])
    );

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('roles', 5)
                ->where(
                    'roles',
                    fn($roles) => collect($roles)->pluck('value')->all() === [
                        'owner',
                        'admin',
                        'manager',
                        'member',
                        'team-lead',
                    ]
                )
        );
});

test('a user without ManageRoles cannot view the roles page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('roles.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('the roles matrix reflects the real permission mapping', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('roles', 4)
                ->where(
                    'roles',
                    fn($roles) => collect($roles)
                        ->firstWhere('value', 'owner')['label'] === 'Owner'
                )
                ->where(
                    'roles',
                    fn($roles) => collect($roles)
                        ->firstWhere('value', 'member')['label'] === 'Developer'
                )
                ->where(
                    'roles',
                    fn($roles) => collect($roles)
                        ->firstWhere('value', 'member')['permissions']['manage roles'] === false
                )
        );
});

test('the workspace admin role holds the team and user dashboards in the roles matrix', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('roles', function ($roles): bool {
                    $permissions = collect($roles)->firstWhere('value', DefaultOrganizationRoles::ADMIN)['permissions'];

                    return $permissions[OrganizationPermission::ViewTeamDashboard->value] === true
                        && $permissions[OrganizationPermission::ViewUserDashboard->value] === true;
                })
        );
});

test('the owner role shows every permission as granted in the roles matrix, even when its rows are missing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail()
        ->rolePermissions()
        ->whereIn('permission', [OrganizationPermission::ManageAlerts, OrganizationPermission::ApproveTimeOff])
        ->delete());

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('roles', fn($roles): bool => !in_array(false, collect($roles)->firstWhere('value', DefaultOrganizationRoles::OWNER)['permissions'], true))
        );
});
