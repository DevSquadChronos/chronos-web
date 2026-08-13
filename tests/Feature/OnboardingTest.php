<?php

declare(strict_types = 1);

use App\Enums\OrganizationRole;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;

test('users without an organization can view the onboarding page', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertOk();
});

test('users with an organization are redirected away from onboarding', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertRedirect(route('dashboard'));
});

test('submitting the onboarding form creates an organization owned by the user', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $user->refresh();

    expect($user->currentOrganization?->name)->toBe('Acme Inc')
        ->and($user->organizations()->wherePivot('role', OrganizationRole::Owner->value)->exists())->toBeTrue();
});

test('organization name is required', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($user->refresh()->current_organization_id)->toBeNull();
});

test('organizations table has slug and data columns', function () {
    expect(Schema::hasColumns('organizations', ['slug', 'data']))->toBeTrue();
});
