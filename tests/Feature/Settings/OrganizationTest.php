<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('organization settings page is displayed for the owner', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('organization.edit', ['organization' => $user->currentOrganization->slug]))
        ->assertOk();
});

test('the owner can rename the organization', function () {
    $user = User::factory()->withOrganization()->create();
    $slug = $user->currentOrganization->slug;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $slug]), ['name' => 'New name'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.edit', ['organization' => $slug]));

    expect($user->currentOrganization->fresh()->name)->toBe('New name');
});

test('a user without ManageOrganization cannot view the organization settings page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('a user without ManageOrganization cannot rename the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'New name'])
        ->assertForbidden();

    expect($organization->fresh()->name)->not->toBe('New name');
});

test('an admin can view and update the organization settings', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertOk();

    actingAs($admin)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'Renamed by admin'])
        ->assertRedirect(route('organization.edit', ['organization' => $organization->slug]));

    expect($organization->fresh()->name)->toBe('Renamed by admin');
});
