<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an owner can dismiss the checklist and it stops appearing', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('dashboard.get-started.dismiss', ['organization' => $organization->slug]))
        ->assertRedirect();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

test('dismissing persists in the session, not on the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->post(route('dashboard.get-started.dismiss', ['organization' => $organization->slug]));

    expect(session()->get("dashboard.get-started-dismissed.{$organization->id}"))->toBeTrue()
        ->and($organization->fresh()->dashboard_get_started_dismissed)->toBeNull();
});

test('dismissing one organization does not hide the checklist for another', function () {
    $owner         = User::factory()->withOrganization()->create();
    $organization  = $owner->currentOrganization;
    $organization2 = Organization::factory()->create();
    $organization2->addOwner($owner);

    actingAs($owner)->post(route('dashboard.get-started.dismiss', ['organization' => $organization->slug]));

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization2->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('getStarted'));
});

test('an admin cannot dismiss the checklist', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->post(route('dashboard.get-started.dismiss', ['organization' => $organization->slug]))
        ->assertForbidden();

    expect(session()->get("dashboard.get-started-dismissed.{$organization->id}"))->not->toBeTrue();
});

test('a member cannot dismiss the checklist', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->post(route('dashboard.get-started.dismiss', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('a user who does not belong to the organization gets a 404, not a 403', function () {
    $owner   = User::factory()->withOrganization()->create();
    $target  = $owner->currentOrganization;
    $outside = User::factory()->withOrganization()->create();

    actingAs($outside)
        ->post(route('dashboard.get-started.dismiss', ['organization' => $target->slug]))
        ->assertNotFound();
});
