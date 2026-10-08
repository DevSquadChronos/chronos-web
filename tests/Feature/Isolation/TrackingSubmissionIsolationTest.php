<?php

declare(strict_types = 1);

use App\Enums\TrackingSubmissionStatus;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

test('a submission is recorded only in the organization it was sent to', function () {
    $first    = Organization::factory()->create();
    $second   = Organization::factory()->create();
    $member   = activeMemberOf($first);
    $clientId = Str::uuid()->toString();

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER)]);

    $startedAt = CarbonImmutable::now()->subMinutes(30)->startOfSecond()->toIso8601ZuluString('millisecond');
    $payload   = [
        'client_session_id' => $clientId,
        'task_id'           => taskReachableBy($first, $member),
        'started_at'        => $startedAt,
        'status'            => 'running',
        'periods'           => [['started_at' => $startedAt, 'ended_at' => null]],
    ];

    $this->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$first->slug}/tracking/sessions", $payload)->assertAccepted();

    $first->run(function () use ($clientId) {
        expect(TrackingSubmission::query()->count())->toBe(1)
            ->and(TrackingSession::query()->forClientSession($clientId)->count())->toBe(1);
    });
    $second->run(function () {
        expect(TrackingSubmission::query()->count())->toBe(0)
            ->and(TrackingSession::query()->count())->toBe(0);
    });
});

test('draining a session does not touch the same client session id in another organization', function () {
    $first    = Organization::factory()->create();
    $second   = Organization::factory()->create();
    $member   = activeMemberOf($first);
    $clientId = Str::uuid()->toString();

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER)]);

    $other = $second->run(fn(): TrackingSubmission => TrackingSubmission::factory()->timeReport()->forSession($clientId)->create(['user_id' => $member->id]));

    $session = $first->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create(['client_session_id' => $clientId]));
    $mine    = $first->run(fn(): TrackingSubmission => TrackingSubmission::factory()->timeReport()->forSession($clientId)->create(['user_id' => $member->id]));

    $first->run(fn() => new App\Jobs\ProcessTrackingSubmissions($first->id, $clientId)->handle(app(App\Actions\Tracking\ProcessTrackingSubmission::class)));

    $first->run(fn() => expect($mine->fresh()->status)->toBe(TrackingSubmissionStatus::Processed)
        ->and($session->fresh()->unsynced_elapsed_ms)->toBe(5000));
    $second->run(fn() => expect($other->fresh()->status)->toBe(TrackingSubmissionStatus::Pending));
});

test('another organization cannot send submissions for a session it does not own', function () {
    Queue::fake();

    $first    = Organization::factory()->create();
    $second   = Organization::factory()->create();
    $member   = activeMemberOf($first);
    $clientId = Str::uuid()->toString();

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER)]);

    $first->run(fn() => TrackingSession::factory()->startedBy($member)->create(['client_session_id' => $clientId]));

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson("/api/organizations/{$second->slug}/tracking/sessions/{$clientId}/activity", [
            'mouse_activity_percent'    => 40,
            'keyboard_activity_percent' => 20,
            'captured_at'               => now()->toIso8601String(),
        ])
        ->assertNotFound();

    $second->run(fn() => expect(TrackingSubmission::query()->count())->toBe(0));
});
