<?php

declare(strict_types = 1);

use App\Http\Resources\Api\Auth\MemberResource;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Seeds a code exactly as the authorize page would, so this endpoint can be
 * exercised without driving the browser flow.
 *
 * @return array{0: string, 1: string}
 */
function seedDesktopCode(User $user, ?string $redirectUri = null): array
{
    $verifier = Str::random(64);

    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    $code = Str::random(64);

    Cache::put(
        'desktop-auth-code:' . hash('sha256', $code),
        [
            'user_id'        => $user->id,
            'code_challenge' => $challenge,
            'redirect_uri'   => $redirectUri ?? config('services.chronos_app.callback_uri'),
        ],
        now()->addMinutes(2),
    );

    return [$code, $verifier];
}

test('a fresh code and its matching verifier return a token and the member', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    [$code, $verifier] = seedDesktopCode($user);

    $response = $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['token', 'member' => ['id', 'email', 'name']]);

    expect($response->json('member.email'))->toBe('member@example.com')
        ->and($response->json('token'))->toBeString()->not->toBeEmpty();
});

test('the issued token is a chronos sanctum token', function (): void {
    $user = User::factory()->create();

    [$code, $verifier] = seedDesktopCode($user);

    $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ])->assertOk();

    $token = PersonalAccessToken::query()
        ->where('tokenable_id', $user->id)
        ->where('name', 'chronos-app')
        ->first();

    expect($token)->not->toBeNull();
});

test('the response carries the token and the member resource', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    [$code, $verifier] = seedDesktopCode($user);

    $response = $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ]);

    expect(array_keys($response->json()))->toBe(['token', 'member'])
        ->and($response->json('member'))->toBe(MemberResource::make($user)->resolve());
});

test('exchanging the same code twice fails the second attempt', function (): void {
    $user = User::factory()->create();

    [$code, $verifier] = seedDesktopCode($user);

    $payload = ['code' => $code, 'code_verifier' => $verifier];

    $this->postJson('/api/auth/desktop/token', $payload)->assertOk();

    $second = $this->postJson('/api/auth/desktop/token', $payload);

    $second->assertStatus(400);
    $second->assertExactJson(['error' => 'invalid_or_expired_code']);
});

test('a code older than two minutes fails with invalid_or_expired_code', function (): void {
    $user = User::factory()->create();

    [$code, $verifier] = seedDesktopCode($user);

    $this->travel(3)->minutes();

    $response = $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ]);

    $response->assertStatus(400);
    $response->assertExactJson(['error' => 'invalid_or_expired_code']);
});

test('a code that was never issued fails with invalid_or_expired_code', function (): void {
    $response = $this->postJson('/api/auth/desktop/token', [
        'code'          => 'never-issued-code',
        'code_verifier' => Str::random(64),
    ]);

    $response->assertStatus(400);
    $response->assertExactJson(['error' => 'invalid_or_expired_code']);
});

test('a valid code with the wrong verifier issues no token', function (): void {
    $user = User::factory()->create();

    [$code] = seedDesktopCode($user);

    $response = $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => Str::random(64),
    ]);

    $response->assertStatus(400);
    $response->assertExactJson(['error' => 'invalid_code_verifier']);

    expect(PersonalAccessToken::query()->where('tokenable_id', $user->id)->exists())->toBeFalse();
});

test('a wrong verifier burns the code, so the correct verifier cannot retry', function (): void {
    $user = User::factory()->create();

    [$code, $verifier] = seedDesktopCode($user);

    $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => Str::random(64),
    ])->assertStatus(400);

    $retry = $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ]);

    $retry->assertStatus(400);
    $retry->assertExactJson(['error' => 'invalid_or_expired_code']);
});

test('a missing code_verifier is a validation error and consumes nothing', function (): void {
    $user = User::factory()->create();

    [$code, $verifier] = seedDesktopCode($user);

    $this->postJson('/api/auth/desktop/token', ['code' => $code])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code_verifier');

    $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ])->assertOk();
});

test('a malformed code_verifier is refused before the code is consumed', function (): void {
    $user = User::factory()->create();

    [$code, $verifier] = seedDesktopCode($user);

    $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => 'too-short',
    ])->assertStatus(422)->assertJsonValidationErrors('code_verifier');

    $this->postJson('/api/auth/desktop/token', [
        'code'          => $code,
        'code_verifier' => $verifier,
    ])->assertOk();
});

test('the eleventh attempt in a minute is throttled', function (): void {
    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->postJson('/api/auth/desktop/token', [
            'code'          => 'never-issued-code',
            'code_verifier' => Str::random(64),
        ])->assertStatus(400);
    }

    $this->postJson('/api/auth/desktop/token', [
        'code'          => 'never-issued-code',
        'code_verifier' => Str::random(64),
    ])->assertTooManyRequests();
});

test('a code of a deleted user is refused', function (): void {
    $user              = User::factory()->create();
    [$code, $verifier] = seedDesktopCode($user);
    $user->delete();

    $this->postJson('/api/auth/desktop/token', ['code' => $code, 'code_verifier' => $verifier])
        ->assertBadRequest()
        ->assertExactJson(['error' => 'invalid_or_expired_code']);
});
