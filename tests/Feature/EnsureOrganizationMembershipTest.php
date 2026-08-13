<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('a member can visit an organization they belong to', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard', ['organization' => $user->currentOrganization->slug]))
        ->assertOk();
});

test('a non-member is forbidden from visiting an organization', function () {
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();

    actingAs($user)
        ->get(route('dashboard', ['organization' => $otherOrganization->slug]))
        ->assertForbidden();
});

test('visiting a different organization updates current_organization_id', function () {
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();
    $otherOrganization->addOwner($user);

    actingAs($user)->get(route('dashboard', ['organization' => $otherOrganization->slug]));

    expect($user->refresh()->current_organization_id)->toBe($otherOrganization->id);
});
