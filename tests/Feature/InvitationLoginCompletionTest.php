<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Hash;

test('logging in completes a pending invitation stored in the session', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitee = User::factory()->create(['email' => 'invitee@example.com', 'password' => Hash::make('password')]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->post(route('login.store'), [
            'email'    => 'invitee@example.com',
            'password' => 'password',
        ])
        ->assertRedirect(route('home'));

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeTrue()
        ->and($invitation->fresh()->isAccepted())->toBeTrue();
});

test('logging in with no pending invitation behaves normally', function (): void {
    $user = User::factory()->create(['password' => Hash::make('password')]);

    $this->post(route('login.store'), [
        'email'    => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('logging in as a different user than the invitation does not attach them', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    User::factory()->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    $stranger = User::factory()->create(['password' => Hash::make('password')]);

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->post(route('login.store'), [
            'email'    => $stranger->email,
            'password' => 'password',
        ]);

    expect($organization->users()->where('users.id', $stranger->id)->exists())->toBeFalse()
        ->and($invitation->fresh()->isAccepted())->toBeFalse();
});

test('the login page pre-fills the invited email when a pending invitation is in the session', function (): void {
    $organization = Organization::factory()->create();
    $owner        = User::factory()->create();

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'invited_by'      => $owner->id,
    ]);

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->get(route('login'))
        ->assertInertia(fn($page) => $page->where('email', 'invitee@example.com'));
});

test('a json login completes a pending invitation and answers with json', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitee = User::factory()->create(['email' => 'invitee@example.com', 'password' => Hash::make('password')]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->postJson(route('login.store'), [
            'email'    => 'invitee@example.com',
            'password' => 'password',
        ])
        ->assertOk()
        ->assertExactJson(['two_factor' => false]);

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeTrue()
        ->and($invitation->fresh()->isAccepted())->toBeTrue();
});
