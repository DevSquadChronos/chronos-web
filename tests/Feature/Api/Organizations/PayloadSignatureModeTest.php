<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SigningKey;
use App\Models\TrackingSession;
use App\Models\User;

/** @return array{organization: Organization, member: User, key: SigningKey, session: TrackingSession, path: string} */
function modeContext(): array
{
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $key          = SigningKey::factory()->for($member)->create();
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $path         = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";

    return ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session, 'path' => $path];
}

const MODE_TIME_REPORT = '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}';

test('enforcement is off by default', function (): void {
    expect(config('signing.enforce'))->toBeFalse();
});

test('log-only mode accepts requests with a failing signature', function (string $case): void {
    config(['signing.enforce' => false]);

    ['member' => $member, 'key' => $key, 'path' => $path] = modeContext();

    $headers = match ($case) {
        'missing'  => [],
        'invalid'  => signatureHeaders($key, 'PATCH', $path, jsonBodyDigest('another body')),
        'outdated' => [...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(MODE_TIME_REPORT)), 'X-Signature-Key-Id' => 'stale'],
    };

    sendRawJson('PATCH', $path, MODE_TIME_REPORT, [...tokenHeaderFor($member), ...$headers])->assertAccepted();
})->with(['missing', 'invalid', 'outdated']);

test('enforce mode rejects the same requests', function (string $case, int $status): void {
    config(['signing.enforce' => true]);

    ['member' => $member, 'key' => $key, 'path' => $path] = modeContext();

    $headers = match ($case) {
        'missing'  => [],
        'invalid'  => signatureHeaders($key, 'PATCH', $path, jsonBodyDigest('another body')),
        'outdated' => [...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(MODE_TIME_REPORT)), 'X-Signature-Key-Id' => 'stale'],
    };

    sendRawJson('PATCH', $path, MODE_TIME_REPORT, [...tokenHeaderFor($member), ...$headers])->assertStatus($status);
})->with([
    'missing'  => ['missing', 400],
    'invalid'  => ['invalid', 400],
    'outdated' => ['outdated', 409],
]);

test('a correctly signed request behaves the same in both modes', function (bool $enforce): void {
    config(['signing.enforce' => $enforce]);

    ['member' => $member, 'key' => $key, 'path' => $path] = modeContext();

    sendRawJson('PATCH', $path, MODE_TIME_REPORT, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest(MODE_TIME_REPORT)),
    ])->assertAccepted();
})->with([true, false]);

test('log-only mode lets an unsigned request reach request validation unchanged', function (): void {
    config(['signing.enforce' => false]);

    ['member' => $member, 'path' => $path] = modeContext();

    sendRawJson('PATCH', $path, '{"elapsed_ms":0}', tokenHeaderFor($member))->assertUnprocessable();
});
