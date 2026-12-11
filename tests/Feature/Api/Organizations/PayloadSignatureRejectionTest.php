<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SigningKey;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['signing.enforce' => true]);
});

/** @return array{organization: Organization, member: User, key: SigningKey, session: TrackingSession} */
function rejectionContext(): array
{
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $key          = SigningKey::factory()->for($member)->create();
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    return compact('organization', 'member', 'key', 'session');
}

/**
 * @return array{0: string, 1: string}
 */
function jsonSyncRoute(string $route, Organization $organization, TrackingSession $session): array
{
    $base = "/api/organizations/{$organization->slug}/tracking/sessions";

    return match ($route) {
        'upsert'   => ['POST', $base],
        'time'     => ['PATCH', "{$base}/{$session->client_session_id}/time"],
        'activity' => ['POST', "{$base}/{$session->client_session_id}/activity"],
    };
}

/** @return array<string, array{string}> */
function jsonSyncRoutes(): array
{
    return ['upsert' => ['upsert'], 'time' => ['time'], 'activity' => ['activity']];
}

/** @return array{fields: array<string, string>, path: string} */
function screenshotRequestFor(Organization $organization, TrackingSession $session): array
{
    return [
        'fields' => [
            'captured_at'   => '2026-10-06T10:00:00+00:00',
            'client_id'     => (string) Str::uuid(),
            'display_index' => '0',
        ],
        'path' => "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/screenshots",
    ];
}

test('a request without a signature gets 400 signature_missing', function (string $route): void {
    ['organization' => $organization, 'member' => $member, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute($route, $organization, $session);

    sendRawJson($method, $path, '{"a":1}', tokenHeaderFor($member))
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_missing']);
})->with(jsonSyncRoutes());

test('a screenshot upload without a signature gets 400 signature_missing', function (): void {
    ['organization' => $organization, 'member' => $member, 'session' => $session] = rejectionContext();

    ['fields' => $fields, 'path' => $path] = screenshotRequestFor($organization, $session);

    $this->withHeaders(tokenHeaderFor($member))
        ->post($path, [...$fields, 'image' => UploadedFile::fake()->createWithContent('s.png', 'abc')])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_missing']);
});

test('a body changed by one byte after signing gets 400 signature_invalid', function (string $route): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute($route, $organization, $session);

    $signedBody = '{"elapsed_ms":1000}';
    $sentBody   = '{"elapsed_ms":1001}';

    sendRawJson($method, $path, $sentBody, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, $method, $path, jsonBodyDigest($signedBody)),
    ])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
})->with(jsonSyncRoutes());

test('a malformed signature header gets 400 signature_invalid', function (string $signature): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    $valid = signatureHeaders($key, $method, $path, jsonBodyDigest('{}'))['X-Signature'];

    $header = match ($signature) {
        'no prefix'    => substr($valid, 3),
        'wrong prefix' => 'v2=' . substr($valid, 3),
        'not hex'      => 'v1=' . str_repeat('z', 64),
        'too short'    => substr($valid, 0, -1),
        'uppercase'    => 'v1=' . strtoupper(substr($valid, 3)),
        'garbage'      => 'garbage',
    };

    sendRawJson($method, $path, '{}', [
        ...tokenHeaderFor($member),
        'X-Signature'        => $header,
        'X-Signature-Key-Id' => $key->key_id,
    ])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
})->with(['no prefix', 'wrong prefix', 'not hex', 'too short', 'uppercase', 'garbage']);

test('a signature made for another session path does not validate', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    $otherSession = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    [$method, $path] = jsonSyncRoute('time', $organization, $session);
    [, $otherPath]   = jsonSyncRoute('time', $organization, $otherSession);

    sendRawJson($method, $path, '{"elapsed_ms":1000}', [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, $method, $otherPath, jsonBodyDigest('{"elapsed_ms":1000}')),
    ])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
});

test('a signature made for another HTTP method does not validate', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [, $path] = jsonSyncRoute('time', $organization, $session);

    sendRawJson('PATCH', $path, '{"elapsed_ms":1000}', [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'POST', $path, jsonBodyDigest('{"elapsed_ms":1000}')),
    ])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
});

test('a signature over the decoded path does not validate', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key] = rejectionContext();

    $organization->run(fn() => TrackingSession::factory()->startedBy($member)->create(['client_session_id' => 'my session']));

    $sentPath    = "/api/organizations/{$organization->slug}/tracking/sessions/my%20session/time";
    $decodedPath = "/api/organizations/{$organization->slug}/tracking/sessions/my session/time";

    sendRawJson('PATCH', $sentPath, '{}', [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $decodedPath, jsonBodyDigest('{}')),
    ])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
});

test('a key id that is not the current one gets 409 signature_key_outdated', function (string $case): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    $signature = signatureHeaders($key, $method, $path, jsonBodyDigest('{}'))['X-Signature'];
    $keyId     = match ($case) {
        'unknown'     => 'key-that-never-existed',
        'other user'  => SigningKey::factory()->create()->key_id,
        'rotated out' => (function () use ($key): string {
            $oldKeyId = $key->key_id;
            $key->delete();
            SigningKey::factory()->for($key->user)->create();

            return $oldKeyId;
        })(),
    };

    sendRawJson($method, $path, '{}', [
        ...tokenHeaderFor($member),
        'X-Signature'        => $signature,
        'X-Signature-Key-Id' => $keyId,
    ])
        ->assertStatus(409)
        ->assertExactJson(['code' => 'signature_key_outdated']);
})->with(['unknown', 'other user', 'rotated out']);

test('a signature without a key id header gets 409 signature_key_outdated', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    sendRawJson($method, $path, '{}', [
        ...tokenHeaderFor($member),
        'X-Signature' => signatureHeaders($key, $method, $path, jsonBodyDigest('{}'))['X-Signature'],
    ])
        ->assertStatus(409)
        ->assertExactJson(['code' => 'signature_key_outdated']);
});

test('a user without any key gets 409 signature_key_outdated', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    $headers = signatureHeaders($key, $method, $path, jsonBodyDigest('{}'));
    $key->delete();

    sendRawJson($method, $path, '{}', [...tokenHeaderFor($member), ...$headers])
        ->assertStatus(409)
        ->assertExactJson(['code' => 'signature_key_outdated']);
});

test('a stored key that cannot be decrypted gets 409 signature_key_outdated', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    $headers = signatureHeaders($key, $method, $path, jsonBodyDigest('{}'));

    DB::table('signing_keys')->where('id', $key->id)->update(['key' => 'not-a-valid-payload']);

    sendRawJson($method, $path, '{}', [...tokenHeaderFor($member), ...$headers])
        ->assertStatus(409)
        ->assertExactJson(['code' => 'signature_key_outdated']);
});

test('a missing signature is reported before an outdated key id', function (): void {
    ['organization' => $organization, 'member' => $member, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    sendRawJson($method, $path, '{}', [...tokenHeaderFor($member), 'X-Signature-Key-Id' => 'stale'])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_missing']);
});

test('a screenshot with a changed image byte or signed field gets 400 signature_invalid', function (string $tamper): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    ['fields' => $fields, 'path' => $path] = screenshotRequestFor($organization, $session);

    $signedBytes = "\x01\x02\x03";
    $headers     = signatureHeaders($key, 'POST', $path, screenshotBodyDigest($fields, $signedBytes));

    $sentBytes  = $tamper === 'image' ? "\x01\x02\x04" : $signedBytes;
    $sentFields = $fields;

    if ($tamper !== 'image') {
        $sentFields[$tamper] = $tamper === 'display_index' ? '1' : 'changed';
    }

    $this->withHeaders([...tokenHeaderFor($member), ...$headers])
        ->post($path, [...$sentFields, 'image' => UploadedFile::fake()->createWithContent('s.png', $sentBytes)])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
})->with(['image', 'captured_at', 'client_id', 'display_index']);

test('a screenshot text field that was sent but not signed gets 400 signature_invalid', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    ['fields' => $fields, 'path' => $path] = screenshotRequestFor($organization, $session);

    $headers = signatureHeaders($key, 'POST', $path, screenshotBodyDigest($fields, "\x01\x02\x03"));

    $this->withHeaders([...tokenHeaderFor($member), ...$headers])
        ->post($path, [...$fields, 'extra_field' => '55', 'image' => UploadedFile::fake()->createWithContent('s.png', "\x01\x02\x03")])
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
});

test('a screenshot without an image gets 400 signature_invalid', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    ['fields' => $fields, 'path' => $path] = screenshotRequestFor($organization, $session);

    $headers = signatureHeaders($key, 'POST', $path, screenshotBodyDigest($fields, "\x01\x02\x03"));

    $this->withHeaders([...tokenHeaderFor($member), ...$headers])
        ->postJson($path, $fields)
        ->assertStatus(400)
        ->assertExactJson(['code' => 'signature_invalid']);
});

test('a tampered body that is also invalid is a 400, never a 422', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    sendRawJson($method, $path, '{"elapsed_ms":0}', [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, $method, $path, jsonBodyDigest('{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}')),
    ])->assertStatus(400);
});

test('a bad signature is reported before the session is looked up', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key] = rejectionContext();

    $path = "/api/organizations/{$organization->slug}/tracking/sessions/" . Str::uuid() . '/time';

    sendRawJson('PATCH', $path, '{}', [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest('different')),
    ])->assertStatus(400);
});

test('an unauthenticated request is still a 401, not a signature error', function (): void {
    ['organization' => $organization, 'session' => $session] = rejectionContext();

    [$method, $path] = jsonSyncRoute('time', $organization, $session);

    sendRawJson($method, $path, '{}')->assertUnauthorized();
});
