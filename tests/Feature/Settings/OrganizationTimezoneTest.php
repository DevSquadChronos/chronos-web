<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('the owner can change the organization timezone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $name         = $organization->name;

    actingAs($owner)
        ->put(route('organization.timezone.update', ['organization' => $organization->slug]), ['timezone' => 'America/Sao_Paulo'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.edit', ['organization' => $organization->slug]));

    expect($organization->fresh()->timezone)->toBe('America/Sao_Paulo')
        ->and($organization->fresh()->name)->toBe($name);
});

test('an admin can change the organization timezone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    actingAs($admin)
        ->put(route('organization.timezone.update', ['organization' => $organization->slug]), ['timezone' => 'America/Sao_Paulo'])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->timezone)->toBe('America/Sao_Paulo');
});

test('a legacy browser timezone alias is saved as its current identifier', function (string $alias, string $expected): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(route('organization.timezone.update', ['organization' => $organization->slug]), ['timezone' => $alias])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->timezone)->toBe($expected);
})->with([
    'india'   => ['Asia/Calcutta', 'Asia/Kolkata'],
    'ukraine' => ['Europe/Kiev', 'Europe/Kyiv'],
]);

test('a role without manage organization cannot change the organization timezone', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    actingAs($member)
        ->put(route('organization.timezone.update', ['organization' => $organization->slug]), ['timezone' => 'America/Sao_Paulo'])
        ->assertForbidden();

    expect($organization->fresh()->timezone)->toBe('UTC');
})->with([
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
]);

test('the timezone must be a valid identifier', function (mixed $value): void {
    $owner = User::factory()->withOrganization()->create();
    $slug  = $owner->currentOrganization->slug;

    actingAs($owner)
        ->put(route('organization.timezone.update', ['organization' => $slug]), ['timezone' => $value])
        ->assertSessionHasErrors('timezone');

    expect($owner->currentOrganization->fresh()->timezone)->toBe('UTC');
})->with([
    'missing' => [null],
    'empty'   => [''],
    'invalid' => ['Mars/Olympus'],
]);

test('the settings page shows the organization timezone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['timezone' => 'Asia/Tokyo']);

    actingAs($owner)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('organization.timezone', 'Asia/Tokyo'));
});
