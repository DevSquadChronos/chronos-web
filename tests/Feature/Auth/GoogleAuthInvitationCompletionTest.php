<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;

test('completing Google sign-in attaches the user to the organization from a pending invitation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitee = User::factory()->create(['email' => 'invitee@example.com', 'google_id' => 'google-555']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')->andReturn(
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getId')->andReturn('google-555');
            $mock->shouldReceive('getEmail')->andReturn('invitee@example.com');
            $mock->shouldReceive('getName')->andReturn('Invitee Admin');
            $mock->shouldReceive('getAvatar')->andReturn(null);
            $mock->user = ['email_verified' => true];
        })
    );

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->get(route('auth.google.callback'))
        ->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($invitee->refresh());

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeTrue()
        ->and($organization->users()->where('users.id', $invitee->id)->first()->pivot->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER)
        ->and($invitation->fresh()->isAccepted())->toBeTrue();
});
