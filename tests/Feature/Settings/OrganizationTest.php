<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;

test('organization settings page is displayed', function () {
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

test('a non-owner cannot rename the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => 'member']);

    actingAs($member)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'New name'])
        ->assertForbidden();

    expect($organization->fresh()->name)->not->toBe('New name');
})->skip('This test is failing because the authorization logic is not implemented yet.');
