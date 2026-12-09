<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;

use function Pest\Laravel\actingAs;

use PragmaRX\Google2FA\Google2FA;

use Tests\TestCase;

function currentTwoFactorCode(User $user): string
{
    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);

    return (new Google2FA())->getCurrentOtp($secret);
}

function actingAsWithConfirmedPassword(User $user): TestCase
{
    return actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

test('enabling two-factor authentication creates a secret and recovery codes but stays pending', function (): void {
    $user = User::factory()->create();

    actingAsWithConfirmedPassword($user)->post(route('two-factor.enable'))->assertRedirect();

    $user->refresh();

    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->recoveryCodes())->toHaveCount(8)
        ->and($user->two_factor_confirmed_at)->toBeNull()
        ->and($user->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('a valid authenticator code confirms two-factor authentication', function (): void {
    $user = User::factory()->create();

    actingAsWithConfirmedPassword($user)->post(route('two-factor.enable'));

    actingAsWithConfirmedPassword($user)
        ->post(route('two-factor.confirm'), ['code' => currentTwoFactorCode($user)])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('an invalid authenticator code does not confirm two-factor authentication', function (): void {
    $user = User::factory()->create();

    actingAsWithConfirmedPassword($user)->post(route('two-factor.enable'));

    actingAsWithConfirmedPassword($user)
        ->post(route('two-factor.confirm'), ['code' => '000000'])
        ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('recovery codes can be regenerated', function (): void {
    $user          = User::factory()->withTwoFactor()->create();
    $originalCodes = $user->recoveryCodes();

    actingAsWithConfirmedPassword($user)->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect();

    expect($user->fresh()->recoveryCodes())->toHaveCount(8)->not->toBe($originalCodes);
});

test('disabling two-factor authentication clears the secret, codes and confirmation', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    actingAsWithConfirmedPassword($user)->delete(route('two-factor.disable'))->assertRedirect();

    $user->refresh();

    expect($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull();
});

test('the security page reports the two-factor state of the account', function (User $user, bool $enabled, bool $pending): void {
    actingAs($user)
        ->get(route('security.edit'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('twoFactorEnabled', $enabled)
            ->where('twoFactorPending', $pending));
})->with([
    'not enabled' => [fn() => User::factory()->create(), false, false],
    'pending'     => [fn() => User::factory()->withPendingTwoFactor()->create(), false, true],
    'enabled'     => [fn() => User::factory()->withTwoFactor()->create(), true, false],
]);

test('the security page lists the organizations that require two-factor authentication', function (): void {
    $strict   = Organization::factory()->requiringTwoFactor()->create(['name' => 'Strict Org']);
    $lenient  = Organization::factory()->create(['name' => 'Lenient Org']);
    $inactive = Organization::factory()->requiringTwoFactor()->create(['name' => 'Left Org']);

    $member = User::factory()->create();

    foreach ([$strict, $lenient] as $organization) {
        $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $inactive->users()->attach($member, [
        'role_id'        => $inactive->roleIdFor(DefaultOrganizationRoles::MEMBER),
        'deactivated_at' => now(),
    ]);

    actingAs($member)
        ->get(route('security.edit'))
        ->assertInertia(fn(Assert $page) => $page
            ->has('requiredByOrganizations', 1)
            ->where('requiredByOrganizations.0.name', 'Strict Org')
            ->where('requiredByOrganizations.0.slug', $strict->slug));
});

test('managing two-factor authentication requires a recently confirmed password', function (string $method, string $routeName): void {
    $user          = User::factory()->withTwoFactor()->create();
    $originalCodes = $user->recoveryCodes();

    actingAs($user)
        ->{$method}(route($routeName))
        ->assertRedirect(route('password.confirm'));

    $user->refresh();

    expect($user->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($user->recoveryCodes())->toBe($originalCodes);
})->with([
    'enable'     => ['post', 'two-factor.enable'],
    'disable'    => ['delete', 'two-factor.disable'],
    'regenerate' => ['post', 'two-factor.regenerate-recovery-codes'],
]);

test('the recovery codes are withheld until the password is confirmed', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    actingAs($user)
        ->getJson(route('two-factor.recovery-codes'))
        ->assertStatus(423)
        ->assertJsonMissing($user->recoveryCodes());

    actingAsWithConfirmedPassword($user)
        ->getJson(route('two-factor.recovery-codes'))
        ->assertOk()
        ->assertExactJson($user->recoveryCodes());
});

test('the setup key and QR code are withheld until the password is confirmed', function (string $routeName): void {
    $user = User::factory()->withPendingTwoFactor()->create();

    actingAs($user)->getJson(route($routeName))->assertStatus(423);
    actingAsWithConfirmedPassword($user)->getJson(route($routeName))->assertOk();
})->with(['two-factor.secret-key', 'two-factor.qr-code']);

test('an expired password confirmation is asked for again', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->subSeconds(config()->integer('auth.password_timeout') + 1)->timestamp])
        ->getJson(route('two-factor.recovery-codes'))
        ->assertStatus(423);
});

test('an account without a password can manage two-factor authentication', function (): void {
    $user = User::factory()->create(['password' => null]);

    actingAs($user)->post(route('two-factor.enable'))->assertRedirect();

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

test('the confirm password page sends the user back to the security settings', function (): void {
    $user = User::factory()->create();

    actingAs($user)->get(route('password.confirm'))->assertOk();

    expect(session('url.intended'))->toBe(route('security.edit'));
});

test('the security page tells the client whether a password confirmation applies', function (): void {
    actingAs(User::factory()->create())
        ->get(route('security.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('hasPassword', true));

    actingAs(User::factory()->create(['password' => null]))
        ->get(route('security.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('hasPassword', false));
});

test('an impersonation session cannot manage two-factor authentication, even with a confirmed password', function (string $method, string $routeName): void {
    $user          = User::factory()->withTwoFactor()->create();
    $originalCodes = $user->recoveryCodes();

    actingAs($user)
        ->withSession(['impersonate' => $user->id, 'auth.password_confirmed_at' => time()])
        ->{$method}(route($routeName))
        ->assertForbidden();

    $user->refresh();

    expect($user->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($user->recoveryCodes())->toBe($originalCodes);
})->with([
    'enable'              => ['post', 'two-factor.enable'],
    'disable'             => ['delete', 'two-factor.disable'],
    'regenerate'          => ['post', 'two-factor.regenerate-recovery-codes'],
    'show recovery codes' => ['getJson', 'two-factor.recovery-codes'],
]);

test('an impersonation session cannot set up two-factor authentication on an account without a password', function (): void {
    $user = User::factory()->create(['password' => null]);

    actingAs($user)
        ->withSession(['impersonate' => $user->id])
        ->post(route('two-factor.enable'))
        ->assertForbidden();

    expect($user->fresh()->two_factor_secret)->toBeNull();
});
