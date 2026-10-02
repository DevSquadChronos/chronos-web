<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;

function invitationAcceptUrl(OrganizationInvitation $invitation): string
{
    return URL::signedRoute('invitations.accept', ['token' => $invitation->token]);
}

test('an already-authenticated matching user is attached immediately', function () {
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

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeTrue();
    expect($invitation->fresh()->isAccepted())->toBeTrue();
    expect($invitee->fresh()->current_organization_id)->toBe($organization->id);
});

test('accepting an invitation with custom permissions grants them as overrides without creating a role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitee = User::factory()->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id'    => $organization->id,
        'email'              => 'invitee@example.com',
        'role'               => DefaultOrganizationRoles::CUSTOM,
        'custom_permissions' => [OrganizationPermission::ManageMembers->value],
        'invited_by'         => $owner->id,
    ]);

    actingAs($invitee)
        ->get(invitationAcceptUrl($invitation))
        ->assertRedirect(route('home'));

    $membership = $organization->users()->where('users.id', $invitee->id)->first();

    expect($membership->pivot->roleSlug())->toBe(DefaultOrganizationRoles::CUSTOM);

    $override = OrganizationUserPermissionOverride::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $invitee->id)
        ->sole();

    expect($override->permission)->toBe(OrganizationPermission::ManageMembers);
    expect($override->granted)->toBeTrue();

    expect($invitee->fresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue();
});

test('an unauthenticated invitee with an existing account is sent to login with the invitation pending', function () {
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

test('an invitee with no account is sent to register with the invitation pending', function () {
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

test('a logged-in user with a different email sees a mismatch message', function () {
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

test('an expired invitation shows the invalid page', function () {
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

test('an already-accepted invitation shows the invalid page', function () {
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
