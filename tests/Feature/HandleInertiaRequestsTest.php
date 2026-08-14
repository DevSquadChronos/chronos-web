<?php

declare(strict_types = 1);

use App\Enums\OrganizationRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('can.manageRoles is true for a user with the ManageRoles permission', function () {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('dashboard', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.manageRoles', true));
});

test('can.manageRoles is false for a user without the ManageRoles permission', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => OrganizationRole::Member->value]);

    actingAs($member)
        ->get(route('dashboard', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.manageRoles', false));
});

test('can.manageRoles is false for a user with no current organization', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertInertia(fn(Assert $page) => $page->where('can.manageRoles', false));
});
