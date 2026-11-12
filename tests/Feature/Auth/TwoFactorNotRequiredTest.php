<?php

declare(strict_types = 1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a member of an organization that does not require it logs in and works with no second step', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = activeMemberOf($owner->currentOrganization);

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
        ->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($member);

    $this->get(route('dashboard.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk();
});

test('the security page shows no requirement for a member of an organization that does not require it', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = activeMemberOf($owner->currentOrganization);

    actingAs($member)
        ->get(route('security.edit'))
        ->assertInertia(fn(Assert $page) => $page
            ->has('requiredByOrganizations', 0)
            ->where('twoFactorEnabled', false));
});

test('turning the requirement off lets a blocked member through again', function (): void {
    $owner        = User::factory()->withTwoFactor()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($owner)
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => true]);

    $this->travel(1)->minute();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('security.edit'));

    actingAs($owner)
        ->withSession(['authenticated_at' => now()->subHour()->timestamp])
        ->put(route('organization.twoFactor.update', ['organization' => $organization->slug]), ['require_two_factor' => false]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();
});
