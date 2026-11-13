<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers can resend an expired invitation', function (): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'email'           => 'nudge@example.com',
        'expires_at'      => now()->subDay(),
        'last_sent_at'    => null,
    ]);
    $originalToken = $invitation->token;
    $createdAt     = $invitation->created_at;

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(OrganizationInvitation::query()->where('organization_id', $organization->id)->count())->toBe(1);

    $invitation->refresh();

    expect($invitation->token)->not->toBe($originalToken)
        ->and($invitation->expires_at->isFuture())->toBeTrue()
        ->and($invitation->last_sent_at)->not->toBeNull()
        ->and($invitation->created_at->equalTo($createdAt))->toBeTrue();

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        fn($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'nudge@example.com'
    );
});

test('a user with ManageMembers can resend a pending invitation', function (): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'expires_at'      => now()->addDay(),
        'last_sent_at'    => null,
    ]);

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    Notification::assertSentOnDemandTimes(OrganizationInvitationReceived::class, 1);
});

test('resending within the cooldown window does not send another email or change the invitation', function (): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'last_sent_at'    => now()->subSeconds(10),
    ]);
    $originalToken = $invitation->token;

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    $invitation->refresh();

    expect($invitation->token)->toBe($originalToken);
    Notification::assertNothingSent();
});

test('a user without ManageMembers cannot resend an invitation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
    ]);

    actingAs($member)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertForbidden();
});

test('an invitation belonging to a different organization cannot be resent from this one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherInvitation = OrganizationInvitation::factory()->create();

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $otherInvitation->id]))
        ->assertNotFound();
});

test('an invitation that was already accepted cannot be resent', function (): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'email'           => 'already@example.com',
        'expires_at'      => now()->addDays(7),
        'accepted_at'     => now()->subMinutes(5),
        'last_sent_at'    => null,
    ]);
    $originalToken  = $invitation->token;
    $originalExpiry = $invitation->expires_at;

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    $invitation->refresh();

    expect($invitation->token)->toBe($originalToken)
        ->and($invitation->expires_at->equalTo($originalExpiry))->toBeTrue()
        ->and($invitation->last_sent_at)->toBeNull();

    Notification::assertNothingSent();
});

test('accepting an invitation stops it from being resent, so a stale members page cannot revive the link', function (): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MEMBER,
        'expires_at'      => now()->addDays(7),
    ]);

    $invitee = User::factory()->create(['email' => 'invitee@example.com']);

    actingAs($invitee)->get(URL::signedRoute('invitations.accept', ['token' => $invitation->token]));

    $acceptedToken = $invitation->refresh()->token;

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    expect($invitation->refresh()->token)->toBe($acceptedToken);

    Notification::assertNothingSent();
});

test('a resent invitation email names the original inviter and carries the new link', function (): void {
    Notification::fake();

    $owner           = User::factory()->withOrganization()->create();
    $organization    = $owner->currentOrganization;
    $originalInviter = User::factory()->create(['name' => 'Rafael Lima']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $originalInviter->id,
        'expires_at'      => now()->subDay(),
        'last_sent_at'    => null,
    ]);

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    $newToken = $invitation->fresh()->token;

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        function (OrganizationInvitationReceived $notification, array $channels, object $notifiable) use ($newToken): bool {
            $html = (string) $notification->toMail($notifiable)->render();

            return str_contains($html, 'Rafael Lima') && str_contains($html, $newToken);
        }
    );
});
