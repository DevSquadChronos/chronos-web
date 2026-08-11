<?php

declare(strict_types = 1);

use App\Models\User;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;

function mockGoogleUser(string $id, string $email, string $name): void
{
    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')->andReturn(
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock) use ($id, $email, $name) {
            $mock->shouldReceive('getId')->andReturn($id);
            $mock->shouldReceive('getEmail')->andReturn($email);
            $mock->shouldReceive('getName')->andReturn($name);
        })
    );
}

test('redirect route sends the admin to Google with the minimum scopes', function () {
    $response = $this->get(route('auth.google.redirect'));

    $response->assertRedirect();

    $location = $response->headers->get('Location');
    expect($location)->toContain('accounts.google.com');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    $scopes = explode(' ', (string) $query['scope']);
    sort($scopes);

    expect($scopes)->toBe(['email', 'openid', 'profile']);
});

test('a new admin is created and logged in on first Google sign-in', function () {
    mockGoogleUser('google-123', 'new@example.com', 'New Admin');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'new@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->google_id)->toBe('google-123');
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->password)->toBeNull();
});

test('an existing password account is linked, not duplicated, when the same email signs in with Google', function () {
    $existing = User::factory()->unverified()->create([
        'email'    => 'existing@example.com',
        'password' => 'password',
    ]);

    mockGoogleUser('google-456', 'existing@example.com', 'Existing Admin');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($existing->refresh());
    $response->assertRedirect(route('dashboard', absolute: false));

    expect(User::query()->where('email', 'existing@example.com')->count())->toBe(1);
    expect($existing->google_id)->toBe('google-456');
    expect($existing->email_verified_at)->not->toBeNull();
});

test('a returning Google admin is recognized by google_id on subsequent sign-ins', function () {
    $user = User::factory()->create(['google_id' => 'google-789']);

    mockGoogleUser('google-789', 'irrelevant@example.com', 'Irrelevant Name');

    $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
});

test('a cancelled Google sign-in returns to login with a generic status and creates no user', function () {
    $response = $this->get(route('auth.google.callback', ['error' => 'access_denied']));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', "We couldn't complete Google sign-in. Please try again.");
    expect(User::query()->count())->toBe(0);
});

test('a failed Google sign-in started from the register page returns to register', function () {
    $this->get(route('auth.google.redirect', ['intent' => 'register']));

    $response = $this->get(route('auth.google.callback', ['error' => 'access_denied']));

    $response->assertRedirect(route('register'));
    $response->assertSessionHas('status');
});
