<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

/**
 * A member of an organization that has required two-factor authentication since the given moment.
 *
 * @return array{0: User, 1: Organization}
 */
function memberOfRequiringOrganization(?User $member = null, ?DateTimeInterface $since = null): array
{
    $owner        = User::factory()->withTwoFactor()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->two_factor_required_at = $since ?? now()->subMinute();
    $organization->save();

    $member ??= User::factory()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    return [$member, $organization];
}

test('a member without two-factor authentication is sent to the security settings', function (): void {
    [$member, $organization] = memberOfRequiringOrganization();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('security.edit'));
});

test('a member with two-factor authentication reaches the organization', function (): void {
    [$member, $organization] = memberOfRequiringOrganization(User::factory()->withTwoFactor()->create());

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();
});

test('a member with unconfirmed two-factor authentication is still sent to the security settings', function (): void {
    [$member, $organization] = memberOfRequiringOrganization(User::factory()->withPendingTwoFactor()->create());

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('security.edit'));
});

test('an organization that does not require it is not gated', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $slug   = $owner->currentOrganization->slug;
    $member = activeMemberOf($owner->currentOrganization);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $slug]))
        ->assertOk();
});

test('a session that started before the requirement was turned on keeps its access', function (): void {
    [$member, $organization] = memberOfRequiringOrganization(since: now());

    actingAs($member)
        ->withSession(['authenticated_at' => now()->subHour()->timestamp])
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();
});

test('a session that started after the requirement was turned on is gated', function (): void {
    [$member, $organization] = memberOfRequiringOrganization(since: now()->subHour());

    actingAs($member)
        ->withSession(['authenticated_at' => now()->timestamp])
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('security.edit'));
});

test('a session with no login stamp is gated', function (): void {
    [$member, $organization] = memberOfRequiringOrganization();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('security.edit'));
});

test('the security settings stay reachable for a blocked member', function (): void {
    [$member] = memberOfRequiringOrganization();

    actingAs($member)
        ->get(route('security.edit'))
        ->assertOk();
});

test('an impersonator is not blocked while viewing as a member without two-factor authentication', function (): void {
    seedPermissions();

    [$member, $organization] = memberOfRequiringOrganization();
    $impersonator            = User::factory()->withOrganization('Impersonator Org')->can(Can::Impersonate)->create();

    actingAs($impersonator)
        ->post(route('impersonation.store', ['user' => $member->id]))
        ->assertRedirect(route('home'));

    $this->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();
});

test('a request that does not expect an Inertia page gets a forbidden response', function (): void {
    [$member, $organization] = memberOfRequiringOrganization();

    actingAs($member)
        ->getJson(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertForbidden()
        ->assertJson(['message' => 'Two-factor authentication is required by this organization.']);
});

test('logging in records when the session started', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(session('authenticated_at'))->toBeInt();
});
