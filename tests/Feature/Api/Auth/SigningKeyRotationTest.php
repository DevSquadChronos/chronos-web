<?php

declare(strict_types = 1);

use App\Actions\Auth\RotateSigningKey;
use App\Models\Organization;
use App\Models\SigningKey;
use App\Models\TrackingSession;

test('after rotation the old key id is outdated and the new key validates', function (): void {
    config(['signing.enforce' => true]);

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $path         = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";
    $body         = '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}';

    $oldKey = $this->withHeaders(tokenHeaderFor($member))->getJson('/api/auth/signing-key')->assertOk()->json();

    $send = fn(SigningKey $key) => sendRawJson('PATCH', $path, $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest($body)),
    ]);

    $send(SigningKey::query()->where('user_id', $member->id)->firstOrFail())->assertAccepted();

    app(RotateSigningKey::class)->handle($member);

    $send(SigningKey::factory()->make(['key_id' => $oldKey['key_id'], 'key' => $oldKey['key']]))
        ->assertStatus(409)
        ->assertExactJson(['code' => 'signature_key_outdated']);

    $newKey = $this->withHeaders(tokenHeaderFor($member))->getJson('/api/auth/signing-key')->assertOk()->json();

    expect($newKey['key_id'])->not->toBe($oldKey['key_id'])
        ->and($newKey['key'])->not->toBe($oldKey['key']);

    $send(SigningKey::factory()->make(['key_id' => $newKey['key_id'], 'key' => $newKey['key']]))->assertAccepted();
});

test('rotating a user without a key does nothing', function (): void {
    $user = App\Models\User::factory()->create();

    app(RotateSigningKey::class)->handle($user);

    expect(SigningKey::query()->count())->toBe(0);
});

test('rotating one user leaves other users keys untouched', function (): void {
    $alice = SigningKey::factory()->create();
    $bruno = SigningKey::factory()->create();

    app(RotateSigningKey::class)->handle($alice->user);

    expect(SigningKey::query()->whereKey($alice->id)->exists())->toBeFalse()
        ->and(SigningKey::query()->whereKey($bruno->id)->exists())->toBeTrue();
});
