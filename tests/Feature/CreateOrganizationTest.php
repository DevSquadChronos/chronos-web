<?php

declare(strict_types = 1);

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('a user can create an additional organization and it becomes their current one', function () {
    $user                   = User::factory()->withOrganization()->create();
    $previousOrganizationId = $user->current_organization_id;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $user->refresh();

    expect($user->current_organization_id)->not->toBe($previousOrganizationId)
        ->and($user->currentOrganization?->name)->toBe('Acme Inc')
        ->and($user->organizations()->wherePivot('role', OrganizationRole::Owner->value)->count())->toBe(2);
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
