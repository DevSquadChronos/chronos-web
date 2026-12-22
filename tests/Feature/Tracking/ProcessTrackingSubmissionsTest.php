<?php

declare(strict_types = 1);

use App\Actions\Tracking\FailTrackingSubmission;
use App\Enums\MeetingApp;
use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TrackingSessionStatus;
use App\Enums\TrackingSubmissionStatus;
use App\Events\TimeEntryChanged;
use App\Jobs\ProcessTrackingSubmissions;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Payloads are built from now(); a second ticking between two of them would change the period start and create a new entry.
beforeEach(fn() => $this->freezeSecond());

function processDrain(Organization $organization, string $clientSessionId): void
{
    $organization->run(fn() => new ProcessTrackingSubmissions($organization->id, $clientSessionId)->handle());
}

/** @return array<string, mixed> */
function processSessionPayload(int $taskId, string $clientSessionId, string $status, ?CarbonImmutable $endedAt = null, ?CarbonImmutable $startedAt = null): array
{
    $startedAt ??= CarbonImmutable::now()->subMinutes(30)->startOfSecond();

    return [
        'client_session_id' => $clientSessionId,
        'task_id'           => $taskId,
        'started_at'        => $startedAt->toIso8601ZuluString('millisecond'),
        'status'            => $status,
        'periods'           => [[
            'started_at' => $startedAt->toIso8601ZuluString('millisecond'),
            'ended_at'   => $endedAt?->toIso8601ZuluString('millisecond'),
        ]],
    ];
}

/** @param array<string, mixed> $payload */
function processSubmit(Organization $organization, User $member, string $state, string $clientSessionId, array $payload = []): TrackingSubmission
{
    return $organization->run(function () use ($member, $state, $clientSessionId, $payload): TrackingSubmission {
        $factory = TrackingSubmission::factory()->forSession($clientSessionId)->{$state}();

        return $factory->create(['user_id' => $member->id] + ($payload === [] ? [] : ['payload' => $payload]));
    });
}

/**
 * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}> $periods
 * @return array<string, mixed>
 */
function processPeriodsPayload(int $taskId, string $clientSessionId, array $periods): array
{
    return [
        'client_session_id' => $clientSessionId,
        'task_id'           => $taskId,
        'started_at'        => $periods[0][0]->toIso8601ZuluString('millisecond'),
        'status'            => 'paused',
        'periods'           => array_map(fn(array $period): array => [
            'started_at' => $period[0]->toIso8601ZuluString('millisecond'),
            'ended_at'   => $period[1]->toIso8601ZuluString('millisecond'),
        ], $periods),
    ];
}

function assertTrackingChangeNotified(User $member, Organization $organization, TimeEntryAdjustmentAction $action): void
{
    Event::assertDispatchedTimes(TimeEntryChanged::class, 1);
    Event::assertDispatched(
        TimeEntryChanged::class,
        fn(TimeEntryChanged $event): bool => $event->userId === $member->id
            && $event->organizationSlug === $organization->slug
            && $event->action === $action,
    );
}

test('a session submission records the session, its periods and their time entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $endedAt      = CarbonImmutable::now()->subMinutes(5)->startOfSecond();

    $submission = processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'paused', $endedAt));

    processDrain($organization, $clientId);

    $organization->run(function () use ($submission, $clientId, $member): void {
        $session = TrackingSession::query()->forClientSession($clientId)->sole();

        expect($session->user_id)->toBe($member->id)
            ->and($session->status)->toBe(TrackingSessionStatus::Paused)
            ->and($session->duration_seconds)->toBe(25 * 60)
            ->and($session->periods()->count())->toBe(1)
            ->and(TimeEntry::query()->count())->toBe(1)
            ->and($submission->fresh()->status)->toBe(TrackingSubmissionStatus::Processed)
            ->and($submission->fresh()->processed_at)->not->toBeNull();
    });
});

test('an activity submission is recorded once even when the same capture arrives twice', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $capturedAt   = now()->startOfSecond()->toIso8601String();
    $payload      = ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 20, 'captured_at' => $capturedAt];

    $first  = processSubmit($organization, $member, 'activity', $session->client_session_id, $payload);
    $second = processSubmit($organization, $member, 'activity', $session->client_session_id, $payload);

    processDrain($organization, $session->client_session_id);

    $organization->run(function () use ($first, $second): void {
        expect(Activity::query()->count())->toBe(1)
            ->and($first->fresh()->status)->toBe(TrackingSubmissionStatus::Processed)
            ->and($second->fresh()->status)->toBe(TrackingSubmissionStatus::Processed);
    });
});

test('an activity submission with counts stores the keystrokes and mouse movements', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    processSubmit($organization, $member, 'activity', $session->client_session_id, [
        'mouse_activity_percent'    => 40,
        'keyboard_activity_percent' => 20,
        'keystrokes'                => 57,
        'mouse_movements'           => 210,
        'captured_at'               => now()->startOfSecond()->toIso8601String(),
    ]);

    processDrain($organization, $session->client_session_id);

    $organization->run(function (): void {
        $activity = Activity::query()->sole();

        expect($activity->keystrokes)->toBe(57)
            ->and($activity->mouse_movements)->toBe(210);
    });
});

test('a time report adds to the unsynced elapsed time', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);
    processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 3000, 'captured_at' => now()->toIso8601String()]);

    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect($session->fresh()->unsynced_elapsed_ms)->toBe(8000));
});

test('a processed submission is never applied again', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);

    processDrain($organization, $session->client_session_id);
    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect($session->fresh()->unsynced_elapsed_ms)->toBe(5000));
});

test('an effect is rolled back together with its processed mark', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $submission = processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);

    TrackingSubmission::saving(function (TrackingSubmission $saving): void {
        if ($saving->status === TrackingSubmissionStatus::Processed) {
            throw new RuntimeException('Could not mark the submission.');
        }
    });

    try {
        expect(fn() => processDrain($organization, $session->client_session_id))->toThrow(RuntimeException::class);
    } finally {
        TrackingSubmission::clearBootedModels();
    }

    $organization->run(function () use ($session, $submission): void {
        expect($session->fresh()->unsynced_elapsed_ms)->toBe(0)
            ->and($submission->fresh()->status)->toBe(TrackingSubmissionStatus::Pending);
    });
});

test('submissions of one session apply in the order they were accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $running      = processSessionPayload($taskId, $clientId, 'running');
    $report       = fn(int $milliseconds): array => ['elapsed_ms' => $milliseconds, 'captured_at' => now()->toIso8601String()];

    processSubmit($organization, $member, 'session', $clientId, $running);
    processSubmit($organization, $member, 'timeReport', $clientId, $report(5000));
    processSubmit($organization, $member, 'session', $clientId, $running);
    processSubmit($organization, $member, 'timeReport', $clientId, $report(3000));

    processDrain($organization, $clientId);

    $organization->run(fn() => expect(TrackingSession::query()->forClientSession($clientId)->sole()->unsynced_elapsed_ms)->toBe(3000));
});

test('the latest of several updates to one session is the one that stays', function (): void {
    $this->freezeSecond();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));
    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'paused', CarbonImmutable::now()->subMinutes(5)->startOfSecond()));

    processDrain($organization, $clientId);

    $organization->run(function () use ($clientId): void {
        $session = TrackingSession::query()->forClientSession($clientId)->sole();

        expect($session->status)->toBe(TrackingSessionStatus::Paused)
            ->and($session->openPeriod)->toBeNull()
            ->and(TimeEntry::query()->count())->toBe(1);
    });
});

test('a screenshot accepted right after its session is recorded against the period it falls in', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $path         = 'org/screenshot/capture.png';

    Storage::disk(config('filesystems.default'))->put($path, 'image');

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));
    processSubmit($organization, $member, 'screenshot', $clientId, [
        'client_id'     => $captureId = Str::uuid()->toString(),
        'captured_at'   => now()->subMinutes(10)->toIso8601String(),
        'display_index' => 0,
        'disk'          => config('filesystems.default'),
        'path'          => $path,
    ]);

    processDrain($organization, $clientId);

    $organization->run(function () use ($captureId, $path): void {
        $screenshot = Screenshot::query()->where('client_id', $captureId)->sole();

        expect($screenshot->path)->toBe($path)
            ->and($screenshot->time_entry_id)->not->toBeNull();
    });
    Storage::disk(config('filesystems.default'))->assertExists($path);
});

test('a screenshot submission cannot take over another member screenshot that has the same client_id', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $intruder     = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $captureId    = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $intruder);

    $ownerScreenshot = $organization->run(fn(): Screenshot => Screenshot::factory()->withClientId($captureId)->create([
        'user_id' => $owner->id,
        'path'    => 'org/screenshot/owner.png',
    ]));

    processSubmit($organization, $intruder, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));
    processSubmit($organization, $intruder, 'screenshot', $clientId, [
        'client_id'     => $captureId,
        'captured_at'   => now()->subMinutes(10)->toIso8601String(),
        'display_index' => 0,
        'disk'          => config('filesystems.default'),
        'path'          => 'org/screenshot/intruder.png',
    ]);

    expect(fn() => processDrain($organization, $clientId))->toThrow(UniqueConstraintViolationException::class);

    $organization->run(fn() => expect($ownerScreenshot->fresh())
        ->user_id->toBe($owner->id)
        ->path->toBe('org/screenshot/owner.png'));
});

/** @param array<int, array{minutesAgo: int, keystrokes: ?int, mouseMovements: ?int}> $samples */
function processScreenshotAfterActivity(array $samples): Screenshot
{
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $path         = 'org/screenshot/capture.png';

    Storage::disk(config('filesystems.default'))->put($path, 'image');

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));

    foreach ($samples as $sample) {
        processSubmit($organization, $member, 'activity', $clientId, [
            'mouse_activity_percent'    => 40,
            'keyboard_activity_percent' => 20,
            'keystrokes'                => $sample['keystrokes'],
            'mouse_movements'           => $sample['mouseMovements'],
            'captured_at'               => now()->subMinutes($sample['minutesAgo'])->startOfSecond()->toIso8601String(),
        ]);
    }

    processSubmit($organization, $member, 'screenshot', $clientId, [
        'client_id'     => $captureId = Str::uuid()->toString(),
        'captured_at'   => now()->subMinutes(10)->startOfSecond()->toIso8601String(),
        'display_index' => 0,
        'disk'          => config('filesystems.default'),
        'path'          => $path,
    ]);

    processDrain($organization, $clientId);

    return $organization->run(fn(): Screenshot => Screenshot::query()->where('client_id', $captureId)->sole());
}

test('a screenshot sums the counts of the activity samples in its capture window', function (): void {
    $screenshot = processScreenshotAfterActivity([
        ['minutesAgo' => 25, 'keystrokes' => 1000, 'mouseMovements' => 1000],
        ['minutesAgo' => 15, 'keystrokes' => 120, 'mouseMovements' => 300],
        ['minutesAgo' => 12, 'keystrokes' => 80, 'mouseMovements' => null],
    ]);

    expect($screenshot->keystrokes)->toBe(200)
        ->and($screenshot->mouse_movements)->toBe(300);
});

test('a screenshot whose window has no counted activity keeps null counts but still gets percentages', function (): void {
    $screenshot = processScreenshotAfterActivity([
        ['minutesAgo' => 15, 'keystrokes' => null, 'mouseMovements' => null],
    ]);

    expect($screenshot->keystrokes)->toBeNull()
        ->and($screenshot->mouse_movements)->toBeNull()
        ->and($screenshot->mouse_activity_percent)->toBe(40)
        ->and($screenshot->keyboard_activity_percent)->toBe(20);
});

test('a screenshot that falls in no period fails and its stored image is removed', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $path         = 'org/screenshot/orphan.png';

    Storage::disk(config('filesystems.default'))->put($path, 'image');

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));
    $screenshot = processSubmit($organization, $member, 'screenshot', $clientId, [
        'client_id'     => Str::uuid()->toString(),
        'captured_at'   => now()->subDay()->toIso8601String(),
        'display_index' => 0,
        'disk'          => config('filesystems.default'),
        'path'          => $path,
    ]);

    processDrain($organization, $clientId);

    $organization->run(fn() => expect($screenshot->fresh()->status)->toBe(TrackingSubmissionStatus::Failed)
        ->and($screenshot->fresh()->failure)->toBe('no_covering_period')
        ->and(Screenshot::query()->count())->toBe(0));
    Storage::disk(config('filesystems.default'))->assertMissing($path);
});

test('a submission aimed at another member session is refused instead of applied', function (): void {
    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $intruder     = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($owner)->create());

    $submission = processSubmit($organization, $intruder, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);

    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect($submission->fresh()->status)->toBe(TrackingSubmissionStatus::Failed)
        ->and($submission->fresh()->failure)->toBe('session_owner_mismatch')
        ->and($session->fresh()->unsynced_elapsed_ms)->toBe(0));
});

test('a member who left the organization after submitting is not recorded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $submission = processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect($submission->fresh()->failure)->toBe('not_a_member')
        ->and($session->fresh()->unsynced_elapsed_ms)->toBe(0));
});

test('a session on a task the member can no longer reach is not recorded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $strangerTask = $organization->run(fn(): int => Task::factory()->create(['project_id' => Project::factory()->create()->id])->id);

    $submission = processSubmit($organization, $member, 'session', $clientId, processSessionPayload($strangerTask, $clientId, 'running'));

    processDrain($organization, $clientId);

    $organization->run(fn() => expect($submission->fresh()->failure)->toBe('task_unavailable')
        ->and(TrackingSession::query()->count())->toBe(0));
});

test('a submission that keeps failing is marked failed and does not block the rest of its session', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $poison = processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);
    $next   = processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 3000, 'captured_at' => now()->toIso8601String()]);

    new ProcessTrackingSubmissions($organization->id, $session->client_session_id)->failed(new RuntimeException('Database went away.'));

    $organization->run(function () use ($poison, $next, $session): void {
        expect($poison->fresh()->status)->toBe(TrackingSubmissionStatus::Failed)
            ->and($poison->fresh()->failure)->toBe('RuntimeException: Database went away.')
            ->and($next->fresh()->status)->toBe(TrackingSubmissionStatus::Processed)
            ->and($session->fresh()->unsynced_elapsed_ms)->toBe(3000);
    });
});

test('a failure for an organization that no longer exists is ignored', function (): void {
    new ProcessTrackingSubmissions(999_999, Str::uuid()->toString())->failed(new RuntimeException('Gone.'));

    expect(TrackingSubmission::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('a first session submission notifies the member that an entry was created', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));

    Event::fake([TimeEntryChanged::class]);

    processDrain($organization, $clientId);

    assertTrackingChangeNotified($member, $organization, TimeEntryAdjustmentAction::Created);
});

test('pausing a session notifies the member that its entry was updated', function (): void {
    $this->freezeSecond();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $startedAt    = CarbonImmutable::now()->subMinutes(30)->startOfSecond();

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running', startedAt: $startedAt));
    processDrain($organization, $clientId);

    Event::fake([TimeEntryChanged::class]);

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'paused', CarbonImmutable::now()->subMinutes(5)->startOfSecond(), $startedAt));
    processDrain($organization, $clientId);

    assertTrackingChangeNotified($member, $organization, TimeEntryAdjustmentAction::Updated);
});

test('dropping a period notifies the member that its entry was deleted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $start        = CarbonImmutable::now()->subHour()->startOfSecond();
    $first        = [$start, $start->addMinutes(10)];
    $second       = [$start->addMinutes(20), $start->addMinutes(30)];

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [$first, $second]));
    processDrain($organization, $clientId);

    Event::fake([TimeEntryChanged::class]);

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [$first]));
    processDrain($organization, $clientId);

    assertTrackingChangeNotified($member, $organization, TimeEntryAdjustmentAction::Deleted);
    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(1));
});

test('a submission that both adds and drops periods notifies once as updated', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $start        = CarbonImmutable::now()->subHour()->startOfSecond();

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [[$start, $start->addMinutes(10)]]));
    processDrain($organization, $clientId);

    Event::fake([TimeEntryChanged::class]);

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [[$start->addMinutes(20), $start->addMinutes(30)]]));
    processDrain($organization, $clientId);

    assertTrackingChangeNotified($member, $organization, TimeEntryAdjustmentAction::Updated);
});

test('a submission that changes several entries notifies once', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $start        = CarbonImmutable::now()->subHour()->startOfSecond();

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [
        [$start, $start->addMinutes(10)],
        [$start->addMinutes(15), $start->addMinutes(25)],
        [$start->addMinutes(30), $start->addMinutes(40)],
    ]));

    Event::fake([TimeEntryChanged::class]);

    processDrain($organization, $clientId);

    assertTrackingChangeNotified($member, $organization, TimeEntryAdjustmentAction::Created);
    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(3));
});

test('resending an identical session does not notify', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $payload      = processSessionPayload($taskId, $clientId, 'paused', CarbonImmutable::now()->subMinutes(5)->startOfSecond());

    processSubmit($organization, $member, 'session', $clientId, $payload);
    processDrain($organization, $clientId);

    Event::fake([TimeEntryChanged::class]);

    processSubmit($organization, $member, 'session', $clientId, $payload);
    processDrain($organization, $clientId);

    Event::assertNotDispatched(TimeEntryChanged::class);
});

test('a session whose only entry was manually adjusted does not notify', function (): void {
    $this->freezeSecond();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $startedAt    = CarbonImmutable::now()->subMinutes(30)->startOfSecond();

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running', startedAt: $startedAt));
    processDrain($organization, $clientId);

    $organization->run(fn() => TimeEntry::query()->sole()->forceFill(['manually_adjusted_at' => now()])->save());

    Event::fake([TimeEntryChanged::class]);

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'paused', CarbonImmutable::now()->subMinutes(5)->startOfSecond(), $startedAt));
    processDrain($organization, $clientId);

    Event::assertNotDispatched(TimeEntryChanged::class);
});

test('a session on a task the member cannot reach does not notify', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $strangerTask = $organization->run(fn(): int => Task::factory()->create(['project_id' => Project::factory()->create()->id])->id);

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($strangerTask, $clientId, 'running'));

    Event::fake([TimeEntryChanged::class]);

    processDrain($organization, $clientId);

    Event::assertNotDispatched(TimeEntryChanged::class);
});

test('activity and time report submissions do not notify', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    processSubmit($organization, $member, 'activity', $session->client_session_id, ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 20, 'captured_at' => now()->toIso8601String()]);
    processSubmit($organization, $member, 'timeReport', $session->client_session_id, ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()]);

    Event::fake([TimeEntryChanged::class]);

    processDrain($organization, $session->client_session_id);

    Event::assertNotDispatched(TimeEntryChanged::class);
});

test('a session update rolled back with its processed mark does not notify', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);

    processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'running'));

    Event::fake([TimeEntryChanged::class]);

    TrackingSubmission::saving(function (TrackingSubmission $saving): void {
        if ($saving->status === TrackingSubmissionStatus::Processed) {
            throw new RuntimeException('Could not mark the submission.');
        }
    });

    try {
        expect(fn() => processDrain($organization, $clientId))->toThrow(RuntimeException::class);
    } finally {
        TrackingSubmission::clearBootedModels();
    }

    Event::assertNotDispatched(TimeEntryChanged::class);
    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});

test('a queued session on a jira task that a sync retired is still recorded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $endedAt      = CarbonImmutable::now()->subMinutes(5)->startOfSecond();

    $organization->run(fn() => Task::query()->whereKey($taskId)->update(['is_from_jira' => true, 'jira_task_id' => null, 'jira_issue_id' => '10001']));

    $submission = processSubmit($organization, $member, 'session', $clientId, processSessionPayload($taskId, $clientId, 'paused', $endedAt));

    processDrain($organization, $clientId);

    $organization->run(fn() => expect($submission->fresh()->status)->toBe(TrackingSubmissionStatus::Processed)
        ->and(TimeEntry::query()->where('task_id', $taskId)->count())->toBe(1));
});

test('an activity submission with a meeting app stores it', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    processSubmit($organization, $member, 'activity', $session->client_session_id, [
        'mouse_activity_percent'    => 0,
        'keyboard_activity_percent' => 0,
        'meeting_app'               => MeetingApp::SlackHuddle->value,
        'captured_at'               => now()->startOfSecond()->toIso8601String(),
    ]);

    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect(Activity::query()->sole()->meeting_app)->toBe(MeetingApp::SlackHuddle));
});

test('an activity submission queued before meeting apps existed stores none', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    processSubmit($organization, $member, 'activity', $session->client_session_id, [
        'mouse_activity_percent'    => 40,
        'keyboard_activity_percent' => 20,
        'captured_at'               => now()->startOfSecond()->toIso8601String(),
    ]);

    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect(Activity::query()->sole()->meeting_app)->toBeNull());
});

test('a second capture of the same minute does not replace the stored meeting app', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $capturedAt   = now()->startOfSecond()->toIso8601String();
    $sample       = ['mouse_activity_percent' => 0, 'keyboard_activity_percent' => 0, 'captured_at' => $capturedAt];

    processSubmit($organization, $member, 'activity', $session->client_session_id, $sample + ['meeting_app' => MeetingApp::Zoom->value]);
    processSubmit($organization, $member, 'activity', $session->client_session_id, $sample + ['meeting_app' => MeetingApp::SlackHuddle->value]);

    processDrain($organization, $session->client_session_id);

    $organization->run(fn() => expect(Activity::query()->count())->toBe(1)
        ->and(Activity::query()->sole()->meeting_app)->toBe(MeetingApp::Zoom));
});

test('a failed screenshot submission keeps an image that is already recorded', function (): void {
    Storage::fake('local');

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    Storage::disk('local')->put('org/screenshot/kept.png', 'image');

    $submission = processSubmit($organization, $member, 'screenshot', Str::uuid()->toString(), ['disk' => 'local', 'path' => 'org/screenshot/kept.png']);

    $organization->run(function () use ($submission, $member): void {
        Screenshot::factory()->forEntry(TimeEntry::factory()->forUser($member->id)->create())->create(['disk' => 'local', 'path' => 'org/screenshot/kept.png']);

        app(FailTrackingSubmission::class)->handle($submission, new RuntimeException('Deadlock'));
    });

    expect($submission->fresh()->status)->toBe(TrackingSubmissionStatus::Failed);
    Storage::disk('local')->assertExists('org/screenshot/kept.png');
});

test('dropping a period whose entry was already deleted notifies nobody', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $clientId     = Str::uuid()->toString();
    $taskId       = taskReachableBy($organization, $member);
    $start        = CarbonImmutable::now()->subHour()->startOfSecond();
    $first        = [$start, $start->addMinutes(10)];
    $second       = [$start->addMinutes(20), $start->addMinutes(30)];

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [$first, $second]));
    processDrain($organization, $clientId);
    $organization->run(fn() => TimeEntry::query()->where('started_at', $second[0])->sole()->forceDelete());

    Event::fake([TimeEntryChanged::class]);

    processSubmit($organization, $member, 'session', $clientId, processPeriodsPayload($taskId, $clientId, [$first]));
    processDrain($organization, $clientId);

    Event::assertNotDispatched(TimeEntryChanged::class);
    $organization->run(fn() => expect(TrackingSession::query()->sole()->periods()->count())->toBe(1)
        ->and(TimeEntry::query()->count())->toBe(1));
});
