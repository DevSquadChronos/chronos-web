<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SigningKey;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** @return array{organization: Organization, member: User, key: SigningKey, session: TrackingSession, path: string} */
function loggingContext(): array
{
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $key          = SigningKey::factory()->for($member)->create();
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $path         = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";

    return compact('organization', 'member', 'key', 'session', 'path');
}

/**
 * @param  array<int, array{0: string, 1: array<string, mixed>}>  $entries
 */
function captureSignatureLog(array &$entries): void
{
    Log::shouldReceive('warning')->andReturnUsing(function (string $message, array $context = []) use (&$entries): void {
        $entries[] = [$message, $context];
    });
}

const LOGGING_BODY = '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}';

test('every rejection code is logged once with the expected context', function (string $case, string $code, bool $enforce) {
    config(['signing.enforce' => $enforce]);

    ['member' => $member, 'key' => $key, 'path' => $path] = loggingContext();

    $headers = match ($case) {
        'missing'  => [],
        'invalid'  => signatureHeaders($key, 'PATCH', $path, jsonBodyDigest('another body')),
        'outdated' => [...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(LOGGING_BODY)), 'X-Signature-Key-Id' => 'stale-key'],
    };

    $entries = [];
    captureSignatureLog($entries);

    sendRawJson('PATCH', $path, LOGGING_BODY, [...tokenHeaderFor($member), ...$headers]);

    expect($entries)->toHaveCount(1);

    [$message, $context] = $entries[0];

    expect($message)->toBe('Payload signature rejected');
    expect($context['code'])->toBe($code);
    expect($context['user_id'])->toBe($member->id);
    expect($context['endpoint'])->toBe('api.organizations.tracking.sessions.time.update');
    expect($context['enforced'])->toBe($enforce);

    $expectedKeys = ['code', 'user_id', 'endpoint', 'enforced', ...($case === 'missing' ? [] : ['key_id'])];

    expect(array_keys($context))->toEqualCanonicalizing($expectedKeys);
})->with([
    'missing, enforce'   => ['missing', 'signature_missing', true],
    'missing, log-only'  => ['missing', 'signature_missing', false],
    'invalid, enforce'   => ['invalid', 'signature_invalid', true],
    'invalid, log-only'  => ['invalid', 'signature_invalid', false],
    'outdated, enforce'  => ['outdated', 'signature_key_outdated', true],
    'outdated, log-only' => ['outdated', 'signature_key_outdated', false],
]);

test('the logged key id is the one the client sent', function () {
    config(['signing.enforce' => true]);

    ['member' => $member, 'key' => $key, 'path' => $path] = loggingContext();

    $entries = [];
    captureSignatureLog($entries);

    sendRawJson('PATCH', $path, LOGGING_BODY, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest('another body')),
    ]);

    expect($entries[0][1]['key_id'])->toBe($key->key_id);
});

test('the log never holds the key, the signature, the body or the identifiers in the path', function () {
    config(['signing.enforce' => true]);

    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session, 'path' => $path] = loggingContext();

    $headers = signatureHeaders($key, 'PATCH', $path, jsonBodyDigest('another body'));

    $entries = [];
    captureSignatureLog($entries);

    sendRawJson('PATCH', $path, LOGGING_BODY, [...tokenHeaderFor($member), ...$headers]);

    $logged = json_encode($entries, JSON_THROW_ON_ERROR);

    expect($logged)
        ->not->toContain($key->key)
        ->not->toContain(substr($headers['X-Signature'], 3))
        ->not->toContain('elapsed_ms')
        ->not->toContain($organization->slug)
        ->not->toContain($session->client_session_id);
});

test('an undecryptable stored key is logged as outdated', function () {
    config(['signing.enforce' => true]);

    ['member' => $member, 'key' => $key, 'path' => $path] = loggingContext();

    $headers = signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(LOGGING_BODY));

    DB::table('signing_keys')->where('id', $key->id)->update(['key' => 'not-a-valid-payload']);

    $entries = [];
    captureSignatureLog($entries);

    sendRawJson('PATCH', $path, LOGGING_BODY, [...tokenHeaderFor($member), ...$headers])->assertStatus(409);

    expect($entries)->toHaveCount(1);
    expect($entries[0][1]['code'])->toBe('signature_key_outdated');
});

test('a hostile key id header is reduced to printable ASCII and capped at 64 characters', function () {
    config(['signing.enforce' => true]);

    ['member' => $member, 'key' => $key, 'path' => $path] = loggingContext();

    $entries = [];
    captureSignatureLog($entries);

    sendRawJson('PATCH', $path, LOGGING_BODY, [
        ...tokenHeaderFor($member),
        'X-Signature'        => signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(LOGGING_BODY))['X-Signature'],
        'X-Signature-Key-Id' => "ab\tcd\x01" . str_repeat('x', 200),
    ]);

    $loggedKeyId = $entries[0][1]['key_id'];

    expect(strlen($loggedKeyId))->toBe(64);
    expect($loggedKeyId)->toMatch('/^[\x20-\x7E]+$/');
    expect($loggedKeyId)->toStartWith('abcdxxx');
});

test('a correctly signed request is not logged', function () {
    config(['signing.enforce' => true]);

    ['member' => $member, 'key' => $key, 'path' => $path] = loggingContext();

    Log::spy();

    sendRawJson('PATCH', $path, LOGGING_BODY, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(LOGGING_BODY)),
    ])->assertNoContent();

    Log::shouldNotHaveReceived('warning');
});
