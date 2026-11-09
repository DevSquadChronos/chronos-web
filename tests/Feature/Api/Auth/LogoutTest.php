<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SigningKey;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

test('logout revokes the current token and it then fails on me', function (): void {
    $user  = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $logoutResponse = $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/auth/logout');
    $logoutResponse->assertOk();

    Auth::forgetGuards();

    $meResponse = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/auth/me');
    $meResponse->assertStatus(401);
});

test('logout rotates the signing key', function (): void {
    $user = User::factory()->create();
    $key  = SigningKey::factory()->for($user)->create();

    $this->withHeaders(tokenHeaderFor($user))->postJson('/api/auth/logout')->assertOk();

    expect(SigningKey::query()->whereKey($key->id)->exists())->toBeFalse();

    $newKey = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/signing-key')->assertOk();

    expect($newKey->json('key_id'))->not->toBe($key->key_id);
});

test('logout does not create a signing key for a user without one', function (): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))->postJson('/api/auth/logout')->assertOk();

    expect(SigningKey::query()->count())->toBe(0);
});

test('a second device recovers after the first one signs out', function (): void {
    config(['signing.enforce' => true]);

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $path         = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";
    $body         = '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}';

    $deviceA = $member->createToken('device-a')->plainTextToken;
    $deviceB = $member->createToken('device-b')->plainTextToken;

    $fetchKey = function (string $token): SigningKey {
        Auth::forgetGuards();

        $payload = test()->withHeader('Authorization', "Bearer {$token}")->getJson('/api/auth/signing-key')->assertOk();

        return SigningKey::factory()->make(['key_id' => $payload->json('key_id'), 'key' => $payload->json('key')]);
    };

    $send = function (string $token, SigningKey $key) use ($path, $body) {
        Auth::forgetGuards();

        return sendRawJson('PATCH', $path, $body, [
            'Authorization' => "Bearer {$token}",
            ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest($body)),
        ]);
    };

    $staleKey = $fetchKey($deviceB);

    $send($deviceB, $staleKey)->assertAccepted();

    Auth::forgetGuards();
    $this->withHeader('Authorization', "Bearer {$deviceA}")->postJson('/api/auth/logout')->assertOk();

    $send($deviceB, $staleKey)->assertStatus(409);

    $send($deviceB, $fetchKey($deviceB))->assertAccepted();
});
