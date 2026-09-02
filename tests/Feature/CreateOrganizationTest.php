<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user can create an additional organization and it becomes their current one', function () {
    $user                   = User::factory()->withOrganization()->create();
    $previousOrganizationId = $user->current_organization_id;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    $organization = Organization::where('name', 'Acme Inc')->first();

    expect($organization)->not->toBeNull()
        ->and($user->organizations()->wherePivot('role', DefaultOrganizationRoles::OWNER)->count())->toBe(2);

    actingAs($user)->get(route('dashboard.index', ['organization' => $organization->slug]));

    expect($user->refresh()->current_organization_id)
        ->toBe($organization->id)
        ->not->toBe($previousOrganizationId);
});

test('a user cannot own two organizations with the same name', function () {
    $user         = User::factory()->create();
    $organization = Organization::factory()->create(['name' => 'Teste']);
    $organization->addOwner($user);

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Teste'])
        ->assertSessionHasErrors('name');
});

test('organization name is required', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => ''])
        ->assertSessionHasErrors('name');
});

test('an organization cannot be created with a name outside the length boundaries', function (string $name) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => $name])
        ->assertSessionHasErrors('name');

    expect(Organization::where('name', $name)->exists())->toBeFalse();
})->with([
    'too short' => 'a',
    'too long'  => str_repeat('a', 61),
]);

test('an organization can be created with a name at either length boundary', function (int $length) {
    $user = User::factory()->create();
    $name = str_repeat('a', $length);

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => $name])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', $name)->exists())->toBeTrue();
})->with([
    'lower boundary' => 2,
    'upper boundary' => 60,
]);
