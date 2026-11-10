<?php

declare(strict_types = 1);

use App\Models\User;

/** @return array<string, string> */
function callbackRedirectQuery(Illuminate\Testing\TestResponse $response): array
{
    $location = (string) $response->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect(parse_url($location, PHP_URL_SCHEME) . '://' . parse_url($location, PHP_URL_HOST) . parse_url($location, PHP_URL_PATH))
        ->toBe('dtt-app://auth/callback');

    return $query;
}

test('the full redirect, callback, exchange sequence issues a token', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com', 'google_id' => 'google-123']);

    mockGoogleUser('google-123', 'member@example.com', 'Member Name');

    $this->get('/api/auth/google/redirect?state=client-state-abc');

    $callbackResponse = $this->get('/api/auth/google/callback');
    $callbackResponse->assertRedirect();

    $query = callbackRedirectQuery($callbackResponse);
    expect($query['state'])->toBe('client-state-abc')
        ->and($query['code'] ?? null)->toBeString()->not->toBeEmpty();

    $exchangeResponse = $this->postJson('/api/auth/google/exchange', ['code' => $query['code']]);

    $exchangeResponse->assertOk();
    $exchangeResponse->assertJsonStructure(['token', 'member' => ['id', 'email', 'name']]);
    expect($exchangeResponse->json('member.email'))->toBe('member@example.com');
});

test('callback with no matching account redirects with error=no_account and creates no user', function (): void {
    mockGoogleUser('google-unknown', 'unmatched@example.com', 'Unmatched Person');

    $this->get('/api/auth/google/redirect?state=client-state-xyz');

    $callbackResponse = $this->get('/api/auth/google/callback');

    $query = callbackRedirectQuery($callbackResponse);
    expect($query)->toMatchArray(['error' => 'no_account', 'state' => 'client-state-xyz'])
        ->and($query['code'] ?? null)->toBeNull()
        ->and(User::query()->where('email', 'unmatched@example.com')->exists())->toBeFalse();
});

test('callback after consent is cancelled redirects with error=cancelled and echoes state', function (): void {
    $this->get('/api/auth/google/redirect?state=client-state-cancel');

    $callbackResponse = $this->get('/api/auth/google/callback?error=access_denied');

    $query = callbackRedirectQuery($callbackResponse);
    expect($query)->toMatchArray(['error' => 'cancelled', 'state' => 'client-state-cancel']);
});

test('callback ignores a client-supplied state and only echoes what this session actually has', function (): void {
    $user = User::factory()->create(['google_id' => 'google-123']);

    mockGoogleUser('google-123', $user->email, $user->name);

    // No prior call to /api/auth/google/redirect — this session never stored a state.
    $response = $this->get('/api/auth/google/callback?state=attacker-supplied');

    $query = callbackRedirectQuery($response);
    expect($query['state'] ?? '')->not->toBe('attacker-supplied')
        ->and($query['state'] ?? '')->toBeEmpty();
});

test('exchanging the same code twice fails the second attempt', function (): void {
    $user = User::factory()->create(['google_id' => 'google-123']);

    mockGoogleUser('google-123', $user->email, $user->name);

    $this->get('/api/auth/google/redirect?state=abc');
    $callbackResponse = $this->get('/api/auth/google/callback');
    $query            = callbackRedirectQuery($callbackResponse);

    $first  = $this->postJson('/api/auth/google/exchange', ['code' => $query['code']]);
    $second = $this->postJson('/api/auth/google/exchange', ['code' => $query['code']]);

    $first->assertOk();
    $second->assertStatus(400);
    $second->assertJson(['error' => 'invalid_or_expired_code']);
});

test('exchanging an expired code fails with 400 invalid_or_expired_code', function (): void {
    $user = User::factory()->create(['google_id' => 'google-123']);

    mockGoogleUser('google-123', $user->email, $user->name);

    $this->get('/api/auth/google/redirect?state=abc');
    $callbackResponse = $this->get('/api/auth/google/callback');
    $query            = callbackRedirectQuery($callbackResponse);

    $this->travel(3)->minutes();

    $response = $this->postJson('/api/auth/google/exchange', ['code' => $query['code']]);

    $response->assertStatus(400);
    $response->assertJson(['error' => 'invalid_or_expired_code']);
});

test('exchanging an unknown code fails with 400 invalid_or_expired_code', function (): void {
    $response = $this->postJson('/api/auth/google/exchange', ['code' => 'never-issued-code']);

    $response->assertStatus(400);
    $response->assertJson(['error' => 'invalid_or_expired_code']);
});
