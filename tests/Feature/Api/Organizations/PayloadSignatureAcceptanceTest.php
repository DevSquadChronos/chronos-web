<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\SigningKey;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['signing.enforce' => true]);
});

/** @return array{organization: Organization, member: User, key: SigningKey, session: TrackingSession} */
function signedSyncContext(): array
{
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $key          = SigningKey::factory()->for($member)->create();
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    return ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session];
}

function signedSyncTaskFor(Organization $organization, User $member): int
{
    return $organization->run(function () use ($member): int {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return Task::factory()->create(['project_id' => $project->id])->id;
    });
}

function signedSyncOpenSessionFor(Organization $organization, User $member): TrackingSession
{
    return $organization->run(function () use ($member): TrackingSession {
        $session   = TrackingSession::factory()->startedBy($member)->create();
        $timeEntry = TimeEntry::factory()->open()->create(['user_id' => $member->id]);

        TrackingSessionPeriod::factory()->open()->create([
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $timeEntry->id,
        ]);

        return $session;
    });
}

test('the published JSON vector verifies', function (): void {
    $key = SigningKey::factory()->make(['key_id' => 'key-1', 'key' => 'c2VjcmV0LWtleS1mb3ItdGVzdHMtb25seS0zMmJ5dGVzIQ==']);

    $digest = jsonBodyDigest('{"client_session_id":"s1"}');

    expect($digest)->toBe('4282b4896e172690d0b6db9abe68f15a2fbc610b16b8fce72426ae368bce419b')
        ->and(signatureHeaders($key, 'POST', '/api/organizations/acme/tracking/sessions', $digest))->toBe([
            'X-Signature'        => 'v1=339dbc3500f308f2c084f49564be8a3ea65ab5d61947ba2b236e8291fa66e46d',
            'X-Signature-Key-Id' => 'key-1',
        ]);
});

test('the published multipart vector verifies', function (): void {
    $digest = screenshotBodyDigest(
        ['display_index' => '0', 'client_id' => 'abc123', 'captured_at' => '2026-10-06T10:00:00+00:00'],
        "\x01\x02\x03",
    );

    expect($digest)->toBe('fdd9392b0d24c694eb461e0001234805a6471539b7d31e63598ce5938267921b');
});

test('the backend accepts the published JSON vector as correctly signed', function (): void {
    $organization = Organization::factory()->create(['slug' => 'acme']);
    $member       = activeMemberOf($organization);

    SigningKey::factory()->for($member)->withKey('key-1', 'c2VjcmV0LWtleS1mb3ItdGVzdHMtb25seS0zMmJ5dGVzIQ==')->create();

    $response = sendRawJson('POST', '/api/organizations/acme/tracking/sessions', '{"client_session_id":"s1"}', [
        ...tokenHeaderFor($member),
        'X-Signature'        => 'v1=339dbc3500f308f2c084f49564be8a3ea65ab5d61947ba2b236e8291fa66e46d',
        'X-Signature-Key-Id' => 'key-1',
    ]);

    $response->assertUnprocessable();
});

test('a signed session upsert is accepted', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key] = signedSyncContext();

    $body = json_encode([
        'client_session_id' => (string) Str::uuid(),
        'task_id'           => signedSyncTaskFor($organization, $member),
        'started_at'        => '2026-09-04T13:00:00Z',
        'status'            => 'running',
        'periods'           => [['started_at' => '2026-09-04T13:00:00Z', 'ended_at' => null]],
    ], JSON_THROW_ON_ERROR);
    $path = "/api/organizations/{$organization->slug}/tracking/sessions";

    $response = sendRawJson('POST', $path, $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'POST', $path, jsonBodyDigest($body)),
    ]);

    $response->assertAccepted();
});

test('a signed time report is accepted', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = signedSyncContext();

    $body = json_encode(['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR);
    $path = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";

    $response = sendRawJson('PATCH', $path, $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest($body)),
    ]);

    $response->assertAccepted();
});

test('a signed activity report is accepted', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = signedSyncContext();

    $body = json_encode([
        'mouse_activity_percent'    => 40,
        'keyboard_activity_percent' => 71,
        'captured_at'               => now()->toIso8601String(),
    ], JSON_THROW_ON_ERROR);
    $path = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/activity";

    $response = sendRawJson('POST', $path, $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'POST', $path, jsonBodyDigest($body)),
    ]);

    $response->assertAccepted();
});

test('a signed screenshot upload is accepted', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $key          = SigningKey::factory()->for($member)->create();
    $session      = signedSyncOpenSessionFor($organization, $member);

    $image  = UploadedFile::fake()->image('screenshot.png');
    $fields = [
        'captured_at'   => now()->toIso8601String(),
        'client_id'     => (string) Str::uuid(),
        'display_index' => '0',
    ];
    $path = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/screenshots";

    $response = $this->withHeaders([
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'POST', $path, screenshotBodyDigest($fields, (string) file_get_contents($image->getRealPath()))),
    ])->post($path, [...$fields, 'image' => $image]);

    $response->assertAccepted();
});

test('a screenshot upload signs every text field it sends', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $key          = SigningKey::factory()->for($member)->create();
    $session      = signedSyncOpenSessionFor($organization, $member);

    $image  = UploadedFile::fake()->image('screenshot.png');
    $fields = [
        'captured_at'   => now()->toIso8601String(),
        'client_id'     => (string) Str::uuid(),
        'display_index' => '0',
        'extra_field'   => '55',
    ];
    $path = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/screenshots";

    $response = $this->withHeaders([
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'POST', $path, screenshotBodyDigest($fields, (string) file_get_contents($image->getRealPath()))),
    ])->post($path, [...$fields, 'image' => $image]);

    $response->assertAccepted();
});

test('JSON field order and whitespace do not matter, only the bytes that were signed', function (string $body): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = signedSyncContext();

    $path = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";

    $response = sendRawJson('PATCH', $path, $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest($body)),
    ]);

    $response->assertAccepted();
})->with([
    'compact'        => '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}',
    'reordered'      => '{"captured_at":"2026-10-06T10:00:00+00:00","elapsed_ms":1000}',
    'pretty-printed' => "{\n    \"elapsed_ms\": 1000,\n    \"captured_at\": \"2026-10-06T10:00:00+00:00\"\n}",
]);

test('the path is signed as sent, with percent-encoding kept', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key] = signedSyncContext();

    $session = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create(['client_session_id' => 'my session']));

    $body = '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}';
    $path = "/api/organizations/{$organization->slug}/tracking/sessions/my%20session/time";

    expect($session->client_session_id)->toBe('my session');

    $response = sendRawJson('PATCH', $path, $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest($body)),
    ]);

    $response->assertAccepted();
});

test('the query string is not part of the signed path', function (): void {
    ['organization' => $organization, 'member' => $member, 'key' => $key, 'session' => $session] = signedSyncContext();

    $body = '{"elapsed_ms":1000,"captured_at":"2026-10-06T10:00:00+00:00"}';
    $path = "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time";

    $response = sendRawJson('PATCH', $path . '?debug=1', $body, [
        ...tokenHeaderFor($member),
        ...signatureHeaders($key, 'PATCH', $path, jsonBodyDigest($body)),
    ]);

    $response->assertAccepted();
});
