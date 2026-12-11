<?php

declare(strict_types = 1);

use App\Models\SigningKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

test('the first request issues a key of at least 32 random bytes', function (): void {
    $user = User::factory()->create();

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key');

    $response->assertOk();
    $response->assertJsonStructure(['key_id', 'key']);
    $response->assertJsonCount(2);

    $bytes = base64_decode($response->json('key'), true);

    expect($bytes)->not->toBeFalse()
        ->and(strlen($bytes))->toBeGreaterThanOrEqual(32)
        ->and($response->json('key_id'))->toBeString()->not->toBeEmpty();
});

test('repeated requests return the same key and keep a single row', function (): void {
    $user = User::factory()->create();

    $first  = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();
    $second = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();

    expect($second->json())->toBe($first->json())
        ->and(SigningKey::query()->where('user_id', $user->id)->count())->toBe(1);
});

test('the key endpoint requires a valid session', function (): void {
    $this->getJson('/api/auth/signing-key')->assertUnauthorized();

    $this->withHeader('Authorization', 'Bearer not-a-real-token')->getJson('/api/auth/signing-key')->assertUnauthorized();

    expect(SigningKey::query()->count())->toBe(0);
});

test('each user gets a different key', function (): void {
    $alice = User::factory()->create();
    $bruno = User::factory()->create();

    $aliceKey = $this->withHeaders(tokenHeaderFor($alice))->getJson('/api/auth/signing-key')->assertOk();
    $brunoKey = $this->withHeaders(tokenHeaderFor($bruno))->getJson('/api/auth/signing-key')->assertOk();

    expect($aliceKey->json('key_id'))->not->toBe($brunoKey->json('key_id'))
        ->and($aliceKey->json('key'))->not->toBe($brunoKey->json('key'));
});

test('two devices of one user share the same key', function (): void {
    $user = User::factory()->create();

    $laptop = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();
    $tablet = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();

    expect($tablet->json())->toBe($laptop->json());
});

test('the response must not be cached', function (): void {
    $user = User::factory()->create();

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the key is stored encrypted, not as plain text', function (): void {
    $user = User::factory()->create();

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();

    $stored = DB::table('signing_keys')->where('user_id', $user->id)->value('key');

    expect($stored)->not->toBe($response->json('key'))->not->toContain($response->json('key'));
});

test('a stored key that can no longer be decrypted is replaced instead of failing', function (): void {
    $user = User::factory()->create();

    $original = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();

    DB::table('signing_keys')->where('user_id', $user->id)->update(['key' => 'not-a-valid-payload']);

    $replacement = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key');

    $replacement->assertOk();
    expect($replacement->json('key_id'))->not->toBe($original->json('key_id'))
        ->and(SigningKey::query()->where('user_id', $user->id)->count())->toBe(1);
});

test('issuing a key writes nothing to the log', function (): void {
    Log::spy();

    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();

    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});
