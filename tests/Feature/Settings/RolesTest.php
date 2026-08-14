<?php

declare(strict_types = 1);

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
                ->has('permissions', 4)
                ->has('roles', 4)
        );
});

test('a user without ManageRoles cannot view the roles page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->get(route('roles.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('invite-only custom roles do not appear in the roles matrix', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Role::create([
        'name'           => 'Custom',
        'slug'           => 'custom-invite-only',
        'is_invite_only' => true,
    ]));

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('roles')
                ->has('roles', 4)
                ->where(
                    'roles',
                    fn($roles) => collect($roles)->firstWhere('value', 'custom-invite-only') === null
                )
        );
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
                        ->firstWhere('value', 'owner')['permissions']['delete organization'] === true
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
