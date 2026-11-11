<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a member can visit an organization they belong to', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $user->currentOrganization->slug]))
        ->assertOk();
});

test('a non-member gets a not found response, not a forbidden one', function (): void {
    // 404 instead of 403 so a non-member can't distinguish "this organization
    // doesn't exist" from "it exists but you don't have access" — the latter
    // would leak the existence of the organization's slug.
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $otherOrganization->slug]))
        ->assertNotFound();
});

test('visiting a different organization updates current_organization_id', function (): void {
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();
    $otherOrganization->addOwner($user);

    actingAs($user)->get(route('dashboard.admin', ['organization' => $otherOrganization->slug]));

    expect($user->refresh()->current_organization_id)->toBe($otherOrganization->id);
});

test('the response for the switched-to organization already reports it as current', function (): void {
    // Regression test: EnsureOrganizationMembership must run before
    // HandleInertiaRequests so the current_organization_id DB write lands
    // before Inertia's shared props are computed on the *same* request.
    // Otherwise the first page rendered after switching organizations would
    // still report the previous organization as current.
    $user              = User::factory()->withOrganization()->create();
    $otherOrganization = Organization::factory()->create();
    $otherOrganization->addOwner($user);

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $otherOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('currentOrganizationId', $otherOrganization->id)
        );
});
