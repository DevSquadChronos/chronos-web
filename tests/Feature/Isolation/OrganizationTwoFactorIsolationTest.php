<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('an owner of one organization cannot change the requirement of another', function (): void {
    $owner      = User::factory()->withTwoFactor()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    actingAs($owner)
        ->put(route('organization.twoFactor.update', ['organization' => $other->slug]), ['require_two_factor' => true])
        ->assertNotFound();

    expect($other->fresh()->requiresTwoFactor())->toBeFalse();
});

test('a requirement on one organization does not gate the same user inside another', function (): void {
    $owner        = User::factory()->withTwoFactor()->withOrganization()->create();
    $strict       = $owner->currentOrganization;
    $lenientOwner = User::factory()->withOrganization()->create();
    $lenient      = $lenientOwner->currentOrganization;

    $strict->two_factor_required_at = now()->subMinute();
    $strict->save();

    $member = User::factory()->create();
    $strict->users()->attach($member, ['role_id' => $strict->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $lenient->users()->attach($member, ['role_id' => $lenient->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $strict->slug]))
        ->assertRedirect(route('security.edit'));

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $lenient->slug]))
        ->assertOk();
});
