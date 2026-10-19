<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a user with ManageRoles can view the roles page', function () {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('roles')
                ->has('permissions', count(OrganizationPermission::cases()))
                ->has('roles', 4)
        );
});

test('the one-off custom permission placeholder is not listed as a role', function () {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where(
                    'roles',
                    fn($roles) => !collect($roles)->pluck('value')->contains(DefaultOrganizationRoles::CUSTOM)
                )
        );
});

test('roles are ordered owner, admin, manager, member, then custom roles', function () {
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

test('a user without ManageRoles cannot view the roles page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('roles.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('the roles matrix reflects the real permission mapping', function () {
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

test('the roles matrix locks the dashboards of owners and workspace admins only', function () {
    $owner = User::factory()->withOrganization()->create();

    $locked = [
        OrganizationPermission::ViewAdminDashboard->value,
        OrganizationPermission::ViewTeamDashboard->value,
        OrganizationPermission::ViewUserDashboard->value,
    ];

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('roles', fn($roles) => collect($roles)->pluck('lockedPermissions', 'value')->all() === [
                    DefaultOrganizationRoles::OWNER   => $locked,
                    DefaultOrganizationRoles::ADMIN   => $locked,
                    DefaultOrganizationRoles::MANAGER => [],
                    DefaultOrganizationRoles::MEMBER  => [],
                ])
        );
});
