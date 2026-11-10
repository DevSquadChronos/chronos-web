<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;

use function Pest\Laravel\actingAs;

use PragmaRX\Google2FA\Google2FA;

function currentTwoFactorCode(User $user): string
{
    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);

    return (new Google2FA())->getCurrentOtp($secret);
}

test('enabling two-factor authentication creates a secret and recovery codes but stays pending', function (): void {
    $user = User::factory()->create();

    actingAs($user)->post(route('two-factor.enable'))->assertRedirect();

    $user->refresh();

    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->recoveryCodes())->toHaveCount(8)
        ->and($user->two_factor_confirmed_at)->toBeNull()
        ->and($user->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('a valid authenticator code confirms two-factor authentication', function (): void {
    $user = User::factory()->create();

    actingAs($user)->post(route('two-factor.enable'));

    actingAs($user)
        ->post(route('two-factor.confirm'), ['code' => currentTwoFactorCode($user)])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('an invalid authenticator code does not confirm two-factor authentication', function (): void {
    $user = User::factory()->create();

    actingAs($user)->post(route('two-factor.enable'));

    actingAs($user)
        ->post(route('two-factor.confirm'), ['code' => '000000'])
        ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('recovery codes can be regenerated', function (): void {
    $user          = User::factory()->withTwoFactor()->create();
    $originalCodes = $user->recoveryCodes();

    actingAs($user)->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect();

    expect($user->fresh()->recoveryCodes())->toHaveCount(8)->not->toBe($originalCodes);
});

test('disabling two-factor authentication clears the secret, codes and confirmation', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    actingAs($user)->delete(route('two-factor.disable'))->assertRedirect();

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
