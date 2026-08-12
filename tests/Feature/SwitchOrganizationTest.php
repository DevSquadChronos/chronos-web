<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('a member can switch to an organization they belong to', function () {
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();
    $otherOrganization->addOwner($user);

    actingAs($user)
        ->post(route('organizations.switch', $otherOrganization))
        ->assertRedirect(route('dashboard'));

    expect($user->refresh()->current_organization_id)->toBe($otherOrganization->id);
});

test('a user cannot switch to an organization they do not belong to', function () {
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();

    actingAs($user)
        ->post(route('organizations.switch', $otherOrganization))
        ->assertForbidden();

    expect($user->refresh()->current_organization_id)->not->toBe($otherOrganization->id);
});
