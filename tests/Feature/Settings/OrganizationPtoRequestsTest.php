<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a new organization allows pto requests', function (): void {
    $organization = Organization::factory()->create();

    expect($organization->allowsPtoRequests())->toBeTrue()
        ->and($organization->fresh()->allowsPtoRequests())->toBeTrue();
});

test('the factory can create an organization that does not allow pto requests', function (): void {
    $organization = Organization::factory()->withoutPtoRequests()->create();

    expect($organization->fresh()->allowsPtoRequests())->toBeFalse();
});

test('the owner can turn pto requests off and on', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $slug  = $owner->currentOrganization->slug;

    actingAs($owner)
        ->put(route('organization.ptoRequests.update', ['organization' => $slug]), ['pto_requests_enabled' => false])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.edit', ['organization' => $slug]));

    expect($owner->currentOrganization->fresh()->allowsPtoRequests())->toBeFalse();

    actingAs($owner)
        ->put(route('organization.ptoRequests.update', ['organization' => $slug]), ['pto_requests_enabled' => true])
        ->assertSessionHasNoErrors();

    expect($owner->currentOrganization->fresh()->allowsPtoRequests())->toBeTrue();
});

test('an admin can turn pto requests off', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    actingAs($admin)
        ->put(route('organization.ptoRequests.update', ['organization' => $organization->slug]), ['pto_requests_enabled' => false])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->allowsPtoRequests())->toBeFalse();
});

test('a member without the manage organization permission cannot change the setting', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    actingAs($member)
        ->put(route('organization.ptoRequests.update', ['organization' => $organization->slug]), ['pto_requests_enabled' => false])
        ->assertForbidden();

    expect($organization->fresh()->allowsPtoRequests())->toBeTrue();
})->with([
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
]);

test('the setting must be a boolean', function (mixed $value): void {
    $owner = User::factory()->withOrganization()->create();
    $slug  = $owner->currentOrganization->slug;

    actingAs($owner)
        ->put(route('organization.ptoRequests.update', ['organization' => $slug]), ['pto_requests_enabled' => $value])
        ->assertSessionHasErrors('pto_requests_enabled');

    expect($owner->currentOrganization->fresh()->allowsPtoRequests())->toBeTrue();
})->with([
    'missing'     => [null],
    'not boolean' => ['sometimes'],
]);

test('the organization settings page exposes the current setting', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('organization.allowPtoRequests', true));

    $organization->pto_requests_enabled = false;
    $organization->save();

    actingAs($owner)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('organization.allowPtoRequests', false));
});
