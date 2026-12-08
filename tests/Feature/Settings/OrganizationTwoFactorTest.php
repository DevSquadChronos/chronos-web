<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a new organization does not require two-factor authentication', function (): void {
    $organization = Organization::factory()->create();

    expect($organization->fresh()->two_factor_required_at)->toBeNull()
        ->and($organization->fresh()->requiresTwoFactor())->toBeFalse();
});

test('the owner can turn the requirement on', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $slug  = $owner->currentOrganization->slug;

    actingAs($owner)
        ->put(route('organization.twoFactor.update', ['organization' => $slug]), ['require_two_factor' => true])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.edit', ['organization' => $slug]));

    expect($owner->currentOrganization->fresh()->requiresTwoFactor())->toBeTrue();
});

test('an admin can turn the requirement on and off', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = User::factory()->withTwoFactor()->create();
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => true])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->requiresTwoFactor())->toBeTrue();

    actingAs($admin)
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => false])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->two_factor_required_at)->toBeNull();
});

test('turning the requirement on again keeps the moment it was first enabled', function (): void {
    $owner        = User::factory()->withTwoFactor()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $enabledAt    = now()->subDay()->startOfSecond();

    $organization->two_factor_required_at = $enabledAt;
    $organization->save();

    actingAs($owner)
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => true]);

    expect($organization->fresh()->two_factor_required_at->equalTo($enabledAt))->toBeTrue();
});

test('turning the requirement off leaves members with their own two-factor authentication', function (): void {
    $owner                                = User::factory()->withTwoFactor()->withOrganization()->create();
    $organization                         = $owner->currentOrganization;
    $organization->two_factor_required_at = now();
    $organization->save();

    $member = User::factory()->withTwoFactor()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => false]);

    expect($member->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('a member without the manage organization permission cannot change the requirement', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    actingAs($member)
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => true])
        ->assertForbidden();

    expect($organization->fresh()->requiresTwoFactor())->toBeFalse();
})->with([
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
]);

test('the requirement must be a boolean', function (mixed $value): void {
    $owner = User::factory()->withOrganization()->create();
    $slug  = $owner->currentOrganization->slug;

    actingAs($owner)
        ->put(route('organization.twoFactor.update', ['organization' => $slug]), ['require_two_factor' => $value])
        ->assertSessionHasErrors('require_two_factor');

    expect($owner->currentOrganization->fresh()->requiresTwoFactor())->toBeFalse();
})->with([
    'missing'     => [null],
    'not boolean' => ['sometimes'],
]);

test('the organization settings page exposes the current requirement', function (): void {
    $owner        = User::factory()->withTwoFactor()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('organization.requireTwoFactor', false));

    $organization->two_factor_required_at = now();
    $organization->save();

    actingAs($owner)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('organization.requireTwoFactor', true));
});
