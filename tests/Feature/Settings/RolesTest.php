<?php

declare(strict_types = 1);

use App\Enums\OrganizationRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a user with ManageRoles can view the roles page', function () {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('settings/roles')
                ->has('permissions', 4)
                ->has('roles', 4)
        );
});

test('a user without ManageRoles cannot view the roles page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => OrganizationRole::Member->value]);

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
                ->where('roles.0.value', 'owner')
                ->where('roles.0.permissions.delete organization', true)
                ->where('roles.3.value', 'member')
                ->where('roles.3.permissions.manage roles', false)
        );
});
