<?php

declare(strict_types = 1);

use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Jobs\ProcessTrackingSubmissions;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function asyncTrackingUrl(Organization $organization, string $suffix = ''): string
{
    return "/api/organizations/{$organization->slug}/tracking/sessions{$suffix}";
}

/** @return array<string, mixed> */
function asyncSessionPayload(int $taskId, ?string $clientSessionId = null): array
{
    $startedAt = CarbonImmutable::now()->subMinutes(30)->startOfSecond();

    return [
        'client_session_id' => $clientSessionId ?? Str::uuid()->toString(),
        'task_id'           => $taskId,
        'started_at'        => $startedAt->toIso8601ZuluString('millisecond'),
        'status'            => 'running',
        'periods'           => [['started_at' => $startedAt->toIso8601ZuluString('millisecond'), 'ended_at' => null]],
    ];
}

function asyncRecordedSessionFor(Organization $organization, User $member): TrackingSession
{
    return $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
}

/** @return array<string, mixed> */
function asyncActivityPayload(): array
{
    return [
        'mouse_activity_percent'    => 40,
        'keyboard_activity_percent' => 20,
        'captured_at'               => now()->toIso8601String(),
    ];
}

/** @return array<string, mixed> */
function asyncScreenshotPayload(): array
{
    return [
        'image'         => UploadedFile::fake()->image('screenshot.png'),
        'captured_at'   => now()->toIso8601String(),
        'display_index' => 0,
        'client_id'     => Str::uuid()->toString(),
    ];
}

function asyncSubmissionCount(Organization $organization, ?TrackingSubmissionStatus $status = null): int
{
    return $organization->run(fn(): int => TrackingSubmission::query()
        ->when($status instanceof TrackingSubmissionStatus, fn($query) => $query->where('status', $status))
        ->count());
}

test('a valid session submission is acknowledged before anything is recorded', function () {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = asyncSessionPayload(taskReachableBy($organization, $member));

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(asyncTrackingUrl($organization), $payload);

    $response->assertAccepted();
    expect(array_keys($response->json('session')))->toBe(['client_session_id', 'task_id', 'started_at', 'status', 'periods']);
    expect($response->json('session.client_session_id'))->toBe($payload['client_session_id']);
    expect($response->json('session.periods.0.ended_at'))->toBeNull();

    $organization->run(function () use ($payload, $member) {
        $submission = TrackingSubmission::query()->sole();

        expect($submission->type)->toBe(TrackingSubmissionType::Session)
            ->and($submission->status)->toBe(TrackingSubmissionStatus::Pending)
            ->and($submission->user_id)->toBe($member->id)
            ->and($submission->client_session_id)->toBe($payload['client_session_id']);
        expect(TrackingSession::query()->count())->toBe(0);
    });

    Queue::assertPushedOn('tracking', ProcessTrackingSubmissions::class);
});

test('an invalid session submission is refused and nothing is queued', function () {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = asyncSessionPayload(taskReachableBy($organization, activeMemberOf($organization)) + 1000);

    $this->withHeaders(tokenHeaderFor($member))->postJson(asyncTrackingUrl($organization), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('task_id');

    expect(asyncSubmissionCount($organization))->toBe(0);
    Queue::assertNotPushed(ProcessTrackingSubmissions::class);
});

test('a session of another member is refused at submission and nothing is queued', function () {
    Queue::fake();

    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $intruder     = activeMemberOf($organization);
    $session      = asyncRecordedSessionFor($organization, $owner);
    $payload      = asyncSessionPayload(taskReachableBy($organization, $intruder), $session->client_session_id);

    $this->withHeaders(tokenHeaderFor($intruder))->postJson(asyncTrackingUrl($organization), $payload)->assertNotFound();

    expect(asyncSubmissionCount($organization))->toBe(0);
});

test('an activity report is acknowledged and stored for processing', function () {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = asyncRecordedSessionFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(asyncTrackingUrl($organization, "/{$session->client_session_id}/activity"), asyncActivityPayload())
        ->assertAccepted()
        ->assertNoContent(202);

    $organization->run(function () {
        expect(TrackingSubmission::query()->sole()->type)->toBe(TrackingSubmissionType::Activity);
        expect(Activity::query()->count())->toBe(0);
    });
});

test('a time report is acknowledged without touching the session', function () {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = asyncRecordedSessionFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->patchJson(asyncTrackingUrl($organization, "/{$session->client_session_id}/time"), [
            'elapsed_ms'  => 5000,
            'captured_at' => now()->toIso8601String(),
        ])
        ->assertAccepted();

    $organization->run(function () use ($session) {
        expect(TrackingSubmission::query()->sole()->type)->toBe(TrackingSubmissionType::TimeReport);
        expect($session->fresh()->unsynced_elapsed_ms)->toBe(0);
    });
});

test('a screenshot is stored, acknowledged with the monitoring settings, and recorded later', function () {
    Queue::fake();
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = asyncRecordedSessionFor($organization, $member);
    $payload      = asyncScreenshotPayload();

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->post(asyncTrackingUrl($organization, "/{$session->client_session_id}/screenshots"), $payload);

    $response->assertAccepted();
    expect($response->json('client_id'))->toBe($payload['client_id']);
    expect($response->json('monitoringSettings'))->toHaveKeys(['screenshotCapture', 'screenshotInterval', 'blurScreenshots', 'idleReminder']);

    $organization->run(function () {
        $submission = TrackingSubmission::query()->sole();

        expect($submission->type)->toBe(TrackingSubmissionType::Screenshot);
        Storage::disk($submission->payload['disk'])->assertExists($submission->payload['path']);
        expect(Screenshot::query()->count())->toBe(0);
    });
});

test('dependent submissions are accepted while the session is still waiting to be recorded', function () {
    Queue::fake();
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = asyncSessionPayload(taskReachableBy($organization, $member));
    $clientId     = $payload['client_session_id'];

    $this->withHeaders(tokenHeaderFor($member))->postJson(asyncTrackingUrl($organization), $payload)->assertAccepted();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(asyncTrackingUrl($organization, "/{$clientId}/activity"), asyncActivityPayload())->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))
        ->patchJson(asyncTrackingUrl($organization, "/{$clientId}/time"), ['elapsed_ms' => 1000, 'captured_at' => now()->toIso8601String()])->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))
        ->post(asyncTrackingUrl($organization, "/{$clientId}/screenshots"), asyncScreenshotPayload())->assertAccepted();

    expect(asyncSubmissionCount($organization, TrackingSubmissionStatus::Pending))->toBe(4);
});

test('another member cannot attach submissions to a session that is waiting to be recorded', function () {
    Queue::fake();
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $intruder     = activeMemberOf($organization);
    $payload      = asyncSessionPayload(taskReachableBy($organization, $owner));
    $clientId     = $payload['client_session_id'];

    $this->withHeaders(tokenHeaderFor($owner))->postJson(asyncTrackingUrl($organization), $payload)->assertAccepted();

    $this->withHeaders(tokenHeaderFor($intruder))
        ->postJson(asyncTrackingUrl($organization, "/{$clientId}/activity"), asyncActivityPayload())->assertNotFound();
    $this->withHeaders(tokenHeaderFor($intruder))
        ->patchJson(asyncTrackingUrl($organization, "/{$clientId}/time"), ['elapsed_ms' => 1000, 'captured_at' => now()->toIso8601String()])->assertNotFound();
    $this->withHeaders(tokenHeaderFor($intruder))
        ->post(asyncTrackingUrl($organization, "/{$clientId}/screenshots"), asyncScreenshotPayload())->assertForbidden();

    expect(asyncSubmissionCount($organization))->toBe(1);
});

test('a session that is neither recorded nor waiting is not found', function () {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(asyncTrackingUrl($organization, "/{$clientId}/activity"), asyncActivityPayload())->assertNotFound();
    $this->withHeaders(tokenHeaderFor($member))
        ->patchJson(asyncTrackingUrl($organization, "/{$clientId}/time"), ['elapsed_ms' => 1000, 'captured_at' => now()->toIso8601String()])->assertNotFound();

    expect(asyncSubmissionCount($organization))->toBe(0);
});

test('a session with too many submissions waiting refuses the next one', function () {
    Queue::fake();
    config(['tracking.max_pending_per_session' => 2]);

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = asyncRecordedSessionFor($organization, $member);
    $url          = asyncTrackingUrl($organization, "/{$session->client_session_id}/time");
    $body         = ['elapsed_ms' => 1000, 'captured_at' => now()->toIso8601String()];

    $this->withHeaders(tokenHeaderFor($member))->patchJson($url, $body)->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))->patchJson($url, $body)->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))->patchJson($url, $body)->assertStatus(429);

    expect(asyncSubmissionCount($organization))->toBe(2);
});

test('a submission the queue refuses is not left behind to be applied twice', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = asyncRecordedSessionFor($organization, $member);

    $this->mock(Dispatcher::class, function ($mock): void {
        $mock->shouldReceive('dispatch')->andThrow(new RuntimeException('Redis is down.'));
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->patchJson(asyncTrackingUrl($organization, "/{$session->client_session_id}/time"), [
            'elapsed_ms'  => 5000,
            'captured_at' => now()->toIso8601String(),
        ])
        ->assertServerError();

    expect(asyncSubmissionCount($organization))->toBe(0);
    $organization->run(fn() => expect($session->fresh()->unsynced_elapsed_ms)->toBe(0));
});

test('a burst of sessions is acknowledged and every one ends up recorded', function () {
    $organization = Organization::factory()->create();
    $members      = collect(range(1, 12))->map(fn() => activeMemberOf($organization));

    $clientIds = $members->map(function (User $member) use ($organization): string {
        $payload = asyncSessionPayload(taskReachableBy($organization, $member));

        $this->withHeaders(tokenHeaderFor($member))->postJson(asyncTrackingUrl($organization), $payload)->assertAccepted();

        return $payload['client_session_id'];
    });

    expect(asyncSubmissionCount($organization, TrackingSubmissionStatus::Processed))->toBe(12);
    expect(asyncSubmissionCount($organization, TrackingSubmissionStatus::Pending))->toBe(0);
    $organization->run(fn() => expect(TrackingSession::query()->whereIn('client_session_id', $clientIds)->count())->toBe(12));
});
