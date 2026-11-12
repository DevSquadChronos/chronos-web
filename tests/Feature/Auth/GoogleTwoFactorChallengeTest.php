<?php

declare(strict_types = 1);

use App\Models\OrganizationAllowedDomain;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

test('a Google user with two-factor authentication is sent to the challenge and is not logged in yet', function (): void {
    $user = User::factory()->withTwoFactor()->create(['google_id' => 'google-2fa-1']);

    mockGoogleUser('google-2fa-1', $user->email, $user->name);

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});

test('a Google user completes the login with a valid authenticator code', function (): void {
    $user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create(['google_id' => 'google-2fa-2']);

    mockGoogleUser('google-2fa-2', $user->email, $user->name);

    $this->get(route('auth.google.callback'));

    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA())->getCurrentOtp('JBSWY3DPEHPK3PXP')])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('a Google user with a wrong code stays logged out', function (): void {
    $user = User::factory()->withTwoFactor()->create(['google_id' => 'google-2fa-3']);

    mockGoogleUser('google-2fa-3', $user->email, $user->name);

    $this->get(route('auth.google.callback'));

    $this->post(route('two-factor.login.store'), ['code' => '000000'])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('the self-join offer is still reached after the challenge', function (): void {
    $owner = User::factory()->withOrganization()->create();

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $owner->currentOrganization->id,
        'domain'          => 'acme-two-factor.test',
        'created_by'      => $owner->id,
    ]);

    $user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create([
        'email'                   => 'person@acme-two-factor.test',
        'google_id'               => 'google-2fa-4',
        'current_organization_id' => null,
    ]);

    mockGoogleUser('google-2fa-4', $user->email, $user->name);

    $this->get(route('auth.google.callback'))->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA())->getCurrentOtp('JBSWY3DPEHPK3PXP')])
        ->assertRedirect(route('join.create'));
});

test('a Google user without two-factor authentication is logged in as before', function (): void {
    $user = User::factory()->create(['google_id' => 'google-2fa-5']);

    mockGoogleUser('google-2fa-5', $user->email, $user->name);

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($user);
});
