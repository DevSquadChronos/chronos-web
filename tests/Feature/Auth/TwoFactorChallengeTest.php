<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

const TWO_FACTOR_TEST_SECRET = 'JBSWY3DPEHPK3PXP';

function logInUpToTheChallenge(User $user): void
{
    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
}

function validAuthenticatorCode(): string
{
    return (new Google2FA())->getCurrentOtp(TWO_FACTOR_TEST_SECRET);
}

test('a user with two-factor authentication is sent to the challenge and is not logged in yet', function (): void {
    $user = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create();

    logInUpToTheChallenge($user);

    $this->assertGuest();
});

test('the challenge page is displayed after the password step', function (): void {
    $user = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create();

    logInUpToTheChallenge($user);

    $this->get(route('two-factor.login'))
        ->assertInertia(fn(Assert $page) => $page->component('auth/two-factor-challenge'));
});

test('the challenge page sends visitors who have not entered a password back to login', function (): void {
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
});

test('a valid authenticator code completes the login', function (): void {
    $user = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create();

    logInUpToTheChallenge($user);

    $this->post(route('two-factor.login.store'), ['code' => validAuthenticatorCode()])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect(session('authenticated_at'))->toBeInt();
});

test('an invalid authenticator code is refused', function (): void {
    $user = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create();

    logInUpToTheChallenge($user);

    $this->post(route('two-factor.login.store'), ['code' => '000000'])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('a recovery code completes the login and cannot be used again', function (): void {
    $user         = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create();
    $recoveryCode = $user->recoveryCodes()[0];

    logInUpToTheChallenge($user);

    $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);

    $this->post(route('logout'));
    $this->assertGuest();

    logInUpToTheChallenge($user);

    $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])
        ->assertSessionHasErrors('recovery_code');

    $this->assertGuest();
});

test('challenge attempts are throttled', function (): void {
    $user = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create();

    logInUpToTheChallenge($user);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');
    }

    $this->post(route('two-factor.login.store'), ['code' => validAuthenticatorCode()])
        ->assertTooManyRequests();

    $this->assertGuest();
});

test('a user without two-factor authentication logs in as before', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('a pending invitation is completed after the challenge', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $invitee      = User::factory()->withTwoFactor(TWO_FACTOR_TEST_SECRET)->create(['email' => 'invitee@example.com']);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->post(route('login.store'), ['email' => $invitee->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    expect($invitation->fresh()->isAccepted())->toBeFalse();

    $this->post(route('two-factor.login.store'), ['code' => validAuthenticatorCode()])
        ->assertRedirect(route('home'));

    expect($organization->users()->where('users.id', $invitee->id)->exists())->toBeTrue()
        ->and($invitation->fresh()->isAccepted())->toBeTrue();
});
