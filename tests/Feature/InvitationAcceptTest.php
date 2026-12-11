<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;

function invitationAcceptUrl(OrganizationInvitation $invitation): string
{
    return URL::signedRoute('invitations.accept', ['token' => $invitation->token]);
}

test('an already-authenticated matching user is attached immediately', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitee = User::factory()->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    actingAs($invitee)
        ->get(invitationAcceptUrl($invitation))
        ->assertRedirect(route('home'));

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeTrue()
        ->and($invitation->fresh()->isAccepted())->toBeTrue()
        ->and($invitee->fresh()->current_organization_id)->toBe($organization->id);
});

test('accepting an invitation for an organization-created role grants exactly that role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn(): Role => Role::factory()->withPermissions(OrganizationPermission::ManageMembers)->create());

    $invitee = User::factory()->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => $role->slug,
        'invited_by'      => $owner->id,
    ]);

    actingAs($invitee)
        ->get(invitationAcceptUrl($invitation))
        ->assertRedirect(route('home'));

    $membership = $organization->users()->where('users.id', $invitee->id)->first();

    expect($membership->pivot->role_id)->toBe($role->id)
        ->and($invitee->fresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($invitee->fresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles))->toBeFalse();
});

test('an invitation whose role was deleted is accepted with the default member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn(): Role => Role::factory()->create());

    $invitee = User::factory()->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => $role->slug,
        'invited_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->delete(route('roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertRedirect();

    actingAs($invitee)
        ->get(invitationAcceptUrl($invitation))
        ->assertRedirect(route('home'));

    $membership = $organization->users()->where('users.id', $invitee->id)->first();

    expect($membership->pivot->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MEMBER));
});

test('an unauthenticated invitee with an existing account is sent to login with the invitation pending', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    User::factory()->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'invited_by'      => $owner->id,
    ]);

    $this->get(invitationAcceptUrl($invitation))
        ->assertRedirect(route('login'))
        ->assertSessionHas('pending_invitation_token', $invitation->token);

    expect($invitation->fresh()->isAccepted())->toBeFalse();
});

test('an invitee with no account is sent to register with the invitation pending', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'brandnew@example.com',
        'invited_by'      => $owner->id,
    ]);

    $this->get(invitationAcceptUrl($invitation))
        ->assertRedirect(route('register'))
        ->assertSessionHas('pending_invitation_token', $invitation->token);
});

test('a logged-in user with a different email sees a mismatch message', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    User::factory()->create(['email' => 'invitee@example.com']);
    $currentlyLoggedIn = User::factory()->create(['email' => 'someone-else@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'invited_by'      => $owner->id,
    ]);

    actingAs($currentlyLoggedIn)
        ->get(invitationAcceptUrl($invitation))
        ->assertInertia(fn($page) => $page->component('invitations/mismatch'));

    expect($invitation->fresh()->isAccepted())->toBeFalse();
});

test('an expired invitation shows the invalid page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'expires_at'      => now()->addMinute(),
    ]);

    $url = invitationAcceptUrl($invitation);

    $this->travel(2)->minutes();

    $this->get($url)->assertInertia(fn($page) => $page->component('invitations/invalid'));
});

test('an already-accepted invitation shows the invalid page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'accepted_at'     => now(),
    ]);

    $this->get(invitationAcceptUrl($invitation))
        ->assertInertia(fn($page) => $page->component('invitations/invalid'));
});
