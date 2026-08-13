<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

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

test('the response for the switched-to organization already reports it as current', function () {
    // Regression test: EnsureOrganizationMembership must run before
    // HandleInertiaRequests so the current_organization_id DB write lands
    // before Inertia's shared props are computed on the *same* request.
    // Otherwise the first page rendered after switching organizations would
    // still report the previous organization as current.
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();
    $otherOrganization->addOwner($user);

    actingAs($user)
        ->get(route('dashboard', ['organization' => $otherOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('currentOrganizationId', $otherOrganization->id)
        );
});
