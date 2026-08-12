<?php

declare(strict_types = 1);

use App\Models\User;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;

function mockGoogleUser(
    string $id,
    string $email,
    string $name,
    ?bool $emailVerified = true,
    ?string $avatar = 'https://lh3.googleusercontent.com/a/avatar-url',
): void {
    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')->andReturn(
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock) use ($id, $email, $name, $emailVerified, $avatar) {
            $mock->shouldReceive('getId')->andReturn($id);
            $mock->shouldReceive('getEmail')->andReturn($email);
            $mock->shouldReceive('getName')->andReturn($name);
            $mock->shouldReceive('getAvatar')->andReturn($avatar);

            if ($emailVerified !== null) {
                $mock->user = ['email_verified' => $emailVerified];
            }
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
    expect($user->avatar)->toBe('https://lh3.googleusercontent.com/a/avatar-url');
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
    expect($existing->refresh()->google_id)->toBe('google-456');
    expect($existing->email_verified_at)->not->toBeNull();
    expect($existing->avatar)->toBe('https://lh3.googleusercontent.com/a/avatar-url');
});

test('a returning Google admin is recognized by google_id on subsequent sign-ins', function () {
    $user = User::factory()->create(['google_id' => 'google-789']);

    mockGoogleUser('google-789', 'irrelevant@example.com', 'Irrelevant Name');

    $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
});

test('a returning Google admin gets their avatar refreshed if it changed on Google', function () {
    $user = User::factory()->create([
        'google_id' => 'google-789',
        'avatar'    => 'https://lh3.googleusercontent.com/a/old-avatar-url',
    ]);

    mockGoogleUser('google-789', 'irrelevant@example.com', 'Irrelevant Name', avatar: 'https://lh3.googleusercontent.com/a/new-avatar-url');

    $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->avatar)->toBe('https://lh3.googleusercontent.com/a/new-avatar-url');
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

test('Google sign-in is rejected when Google reports the e-mail as unverified', function () {
    mockGoogleUser('google-999', 'unverified@example.com', 'Unverified Admin', emailVerified: false);

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', "We couldn't complete Google sign-in. Please try again.");
    expect(User::query()->count())->toBe(0);
});

test('Google sign-in is rejected when Google reports the e-mail as unverified via the verified_email key', function () {
    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')->andReturn(
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('getId')->andReturn('google-999');
            $mock->shouldReceive('getEmail')->andReturn('unverified@example.com');
            $mock->shouldReceive('getName')->andReturn('Unverified Admin');
            $mock->user = ['verified_email' => false];
        })
    );

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', "We couldn't complete Google sign-in. Please try again.");
    expect(User::query()->count())->toBe(0);
});

test('Google sign-in is rejected when the email matches a user already linked to a different google_id', function () {
    $existing = User::factory()->create([
        'email'     => 'existing@example.com',
        'google_id' => 'existing-google-id',
    ]);

    mockGoogleUser('attacker-google-id', 'existing@example.com', 'Attacker Name');

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', "We couldn't complete Google sign-in. Please try again.");
    expect($existing->refresh()->google_id)->toBe('existing-google-id');
});

test('deleting an account frees its email for a brand new Google sign-up', function () {
    $user = User::factory()->create(['email' => 'deleted@example.com']);
    $user->delete();

    mockGoogleUser('google-321', 'deleted@example.com', 'New Owner');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    expect(User::query()->where('email', 'deleted@example.com')->count())->toBe(1);
    expect(User::query()->where('email', 'deleted@example.com')->first()->google_id)->toBe('google-321');
});
