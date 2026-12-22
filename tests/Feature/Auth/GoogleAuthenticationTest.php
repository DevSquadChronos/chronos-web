<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;

test('redirect route sends the admin to Google with the minimum scopes', function (): void {
    $response = $this->get(route('auth.google.redirect'));

    $response->assertRedirect();

    $location = $response->headers->get('Location');
    expect($location)->toContain('accounts.google.com');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    $scopes = explode(' ', (string) $query['scope']);
    sort($scopes);

    expect($scopes)->toBe(['email', 'openid', 'profile']);
});

test('a new admin is created and logged in on first Google sign-in', function (): void {
    mockGoogleUser('google-123', 'new@example.com', 'New Admin');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));

    $user = User::query()->where('email', 'new@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->google_id)->toBe('google-123')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->password)->toBeNull()
        ->and($user->avatar)->toBe('https://lh3.googleusercontent.com/a/avatar-url');
});

test('an existing password account is linked, not duplicated, when the same email signs in with Google', function (): void {
    $existing = User::factory()->unverified()->create([
        'email'    => 'existing@example.com',
        'password' => 'password',
    ]);

    mockGoogleUser('google-456', 'existing@example.com', 'Existing Admin');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($existing->refresh());
    $response->assertRedirect(route('home', absolute: false));

    expect(User::query()->where('email', 'existing@example.com')->count())->toBe(1)
        ->and($existing->refresh()->google_id)->toBe('google-456')
        ->and($existing->email_verified_at)->not->toBeNull()
        ->and($existing->avatar)->toBe('https://lh3.googleusercontent.com/a/avatar-url');
});

test('linking Google to an unverified account discards the password, two-factor and remember token it was registered with', function (): void {
    $existing = User::factory()->unverified()->withTwoFactor()->create([
        'email'          => 'claimed@example.com',
        'password'       => 'registered-by-someone-else',
        'remember_token' => 'remember-token-of-registrant',
    ]);

    mockGoogleUser('google-654', 'claimed@example.com', 'Real Owner');

    $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($existing);

    $existing->refresh();

    expect($existing->password)->toBeNull()
        ->and($existing->two_factor_secret)->toBeNull()
        ->and($existing->two_factor_recovery_codes)->toBeNull()
        ->and($existing->two_factor_confirmed_at)->toBeNull()
        ->and($existing->remember_token)->not->toBe('remember-token-of-registrant');
});

test('linking Google to a verified account keeps its password', function (): void {
    $existing = User::factory()->create([
        'email'    => 'verified@example.com',
        'password' => 'owner-password',
    ]);

    mockGoogleUser('google-655', 'verified@example.com', 'Verified Owner');

    $this->get(route('auth.google.callback'));

    expect(Hash::check('owner-password', (string) $existing->refresh()->password))->toBeTrue();
});

test('a returning Google admin is recognized by google_id on subsequent sign-ins', function (): void {
    $user = User::factory()->create(['google_id' => 'google-789']);

    mockGoogleUser('google-789', 'irrelevant@example.com', 'Irrelevant Name');

    $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
});

test('a returning Google admin gets their avatar refreshed if it changed on Google', function (): void {
    $user = User::factory()->create([
        'google_id' => 'google-789',
        'avatar'    => 'https://lh3.googleusercontent.com/a/old-avatar-url',
    ]);

    mockGoogleUser('google-789', 'irrelevant@example.com', 'Irrelevant Name', avatar: 'https://lh3.googleusercontent.com/a/new-avatar-url');

    $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->avatar)->toBe('https://lh3.googleusercontent.com/a/new-avatar-url');
});

test('a cancelled Google sign-in returns to login with a generic status and creates no user', function (): void {
    $response = $this->get(route('auth.google.callback', ['error' => 'access_denied']));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', "We couldn't complete Google sign-in. Please try again.");
    expect(User::query()->count())->toBe(0);
});

test('a failed Google sign-in started from the register page returns to register', function (): void {
    $this->get(route('auth.google.redirect', ['intent' => 'register']));

    $response = $this->get(route('auth.google.callback', ['error' => 'access_denied']));

    $response->assertRedirect(route('register'));
    $response->assertSessionHas('status');
});

test('Google sign-in is rejected when Google reports the e-mail as unverified', function (): void {
    mockGoogleUser('google-999', 'unverified@example.com', 'Unverified Admin', emailVerified: false);

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', "We couldn't complete Google sign-in. Please try again.");
    expect(User::query()->count())->toBe(0);
});

test('Google sign-in is rejected when Google reports the e-mail as unverified via the verified_email key', function (): void {
    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')->andReturn(
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock): void {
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

test('Google sign-in is rejected when the email matches a user already linked to a different google_id', function (): void {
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

test('deleting an account frees its email for a brand new Google sign-up', function (): void {
    $user = User::factory()->create(['email' => 'deleted@example.com']);
    $user->delete();

    mockGoogleUser('google-321', 'deleted@example.com', 'New Owner');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));

    expect(User::query()->where('email', 'deleted@example.com')->count())->toBe(1)
        ->and(User::query()->where('email', 'deleted@example.com')->first()->google_id)->toBe('google-321');
});

test('a Google failure during the callback is reported and leaves the visitor signed out', function (): void {
    Exceptions::fake();
    Socialite::shouldReceive('driver')->with('google')->andThrow(new RuntimeException('google down'));

    $this->get(route('auth.google.callback'))->assertRedirect();

    $this->assertGuest();
    Exceptions::assertReported(fn(RuntimeException $exception) => $exception->getMessage() === 'google down');
});
