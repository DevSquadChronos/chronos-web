<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers can cancel a pending invitation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    expect(OrganizationInvitation::query()->find($invitation->id))->toBeNull();
});

test('a user without ManageMembers cannot cancel an invitation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
    ]);

    actingAs($member)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertForbidden();

    expect(OrganizationInvitation::query()->find($invitation->id))->not->toBeNull();
});

test('an invitation belonging to a different organization cannot be cancelled from this one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherInvitation = OrganizationInvitation::factory()->create();

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $otherInvitation->id]))
        ->assertNotFound();

    expect(OrganizationInvitation::query()->find($otherInvitation->id))->not->toBeNull();
});

test('a cancelled invitation link no longer admits anyone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'invited_by'      => $owner->id,
    ]);

    $acceptUrl = URL::signedRoute('invitations.accept', ['token' => $invitation->token]);

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    $this->post(route('logout'));

    $this->get($acceptUrl)
        ->assertInertia(fn($page) => $page->component('invitations/invalid'));
});

test('cancelling while the invitee is mid-login attaches them to nothing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitee = User::factory()->create([
        'email'    => 'invitee@example.com',
        'password' => Hash::make('password'),
    ]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    $this->post(route('logout'));

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->post(route('login.store'), [
            'email'    => 'invitee@example.com',
            'password' => 'password',
        ]);

    $this->assertAuthenticatedAs($invitee);

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeFalse();
});

test('an expired invitation can still be cancelled', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'expires_at'      => now()->subDay(),
    ]);

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    expect(OrganizationInvitation::query()->find($invitation->id))->toBeNull();
});
