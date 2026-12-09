<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('security page is displayed', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('security.edit'))
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('settings/security')
                ->where('hasPassword', true),
        );
});

test('security page is displayed for accounts with no password', function (): void {
    $user = User::factory()->create(['password' => null]);

    actingAs($user)
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('settings/security')
                ->where('hasPassword', false),
        );
});

test('password can be updated', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => 'password',
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => 'wrong-password',
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('a user with no password can set one without providing a current password', function (): void {
    $user = User::factory()->create(['password' => null]);

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('the production password policy rejects a password that misses a required character class', function (string $password, string $message): void {
    $user = User::factory()->create();

    app()->detectEnvironment(fn() => 'production');

    // Flipping the env off "testing" re-enables CSRF, so a valid token is supplied.
    $this
        ->actingAs($user)
        ->withSession(['_token' => 'policy-csrf'])
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            '_token'                => 'policy-csrf',
            'current_password'      => 'password',
            'password'              => $password,
            'password_confirmation' => $password,
        ])
        ->assertSessionHasErrors(['password' => $message]);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
})->with([
    'no number'     => ['Correct-Horse-Battery', 'The password field must contain at least one number.'],
    'no symbol'     => ['CorrectHorseBattery42', 'The password field must contain at least one symbol.'],
    'no mixed case' => ['correct-horse-battery-42', 'The password field must contain at least one uppercase and one lowercase letter.'],
    'too short'     => ['Horse-Bat-4', 'The password field must be at least 12 characters.'],
]);

test('the production password policy rejects a password found in a data leak', function (): void {
    $user = User::factory()->create();

    app()->detectEnvironment(fn() => 'production');

    $hash = strtoupper(sha1('Correct-Horse-Battery-42'));
    Http::fake(['api.pwnedpasswords.com/range/' . substr($hash, 0, 5) => Http::response(substr($hash, 5) . ':3')]);

    $this
        ->actingAs($user)
        ->withSession(['_token' => 'policy-csrf'])
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            '_token'                => 'policy-csrf',
            'current_password'      => 'password',
            'password'              => 'Correct-Horse-Battery-42',
            'password_confirmation' => 'Correct-Horse-Battery-42',
        ])
        ->assertSessionHasErrors(['password' => 'The given password has appeared in a data leak. Please choose a different password.']);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

test('outside production a plain eight character password is accepted without a data leak lookup', function (): void {
    $user = User::factory()->create();

    // The leak lookup swallows request failures, so a fake is needed to observe that no lookup happens.
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => 'password',
            'password'              => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])
        ->assertSessionHasNoErrors();

    Http::assertNothingSent();

    expect(Hash::check('abcdefgh', $user->refresh()->password))->toBeTrue();
});

test('the production password policy accepts a password that meets every rule', function (): void {
    $user = User::factory()->create();

    app()->detectEnvironment(fn() => 'production');
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $this
        ->actingAs($user)
        ->withSession(['_token' => 'policy-csrf'])
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            '_token'                => 'policy-csrf',
            'current_password'      => 'password',
            'password'              => 'Correct-Horse-Battery-42',
            'password_confirmation' => 'Correct-Horse-Battery-42',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('Correct-Horse-Battery-42', $user->refresh()->password))->toBeTrue();
});

test('an impersonation session cannot set a password on an account without one', function (): void {
    $user = User::factory()->create(['password' => null]);

    actingAs($user)
        ->withSession(['impersonate' => $user->id])
        ->put(route('user-password.update'), [
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertForbidden();

    expect($user->refresh()->password)->toBeNull();
});
