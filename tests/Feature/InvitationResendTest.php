<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers can resend an expired invitation', function () {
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

    expect($invitation->token)->not->toBe($originalToken);
    expect($invitation->expires_at->isFuture())->toBeTrue();
    expect($invitation->last_sent_at)->not->toBeNull();
    expect($invitation->created_at->equalTo($createdAt))->toBeTrue();

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        fn($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'nudge@example.com'
    );
});

test('a user with ManageMembers can resend a pending invitation', function () {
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

test('resending within the cooldown window does not send another email or change the invitation', function () {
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

test('a user without ManageMembers cannot resend an invitation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
    ]);

    actingAs($member)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertForbidden();
});

test('an invitation belonging to a different organization cannot be resent from this one', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherInvitation = OrganizationInvitation::factory()->create();

    actingAs($owner)
        ->post(route('invitations.resend', ['organization' => $organization->slug, 'invitation' => $otherInvitation->id]))
        ->assertForbidden();
});
