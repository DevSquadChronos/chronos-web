<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Actions\Screencasts\RestoreScreencasts;
use App\Actions\Tracking\UpsertTrackingSession;
use App\Enums\MonitoringScope;
use App\Http\Resources\Api\TrackingSessionResource;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\TrackingSubmission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function trackingSessionsUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tracking/sessions";
}

function activeTrackingSessionUrl(Organization | string $organization): string
{
    return trackingSessionsUrl($organization) . '/active';
}

function trackingMemberOf(Organization $organization, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $user = User::factory()->create();

    $organization->users()->attach($user, ['role_id' => $organization->roleIdFor($role)]);

    return $user;
}

function trackingTaskFor(Organization $organization, User $member): int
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

function trackingTaskOutsideProjectsOf(Organization $organization): int
{
    return $organization->run(function (): int {
        $project = Project::factory()->create();

        return Task::factory()->create(['project_id' => $project->id])->id;
    });
}

/** @param array<int, array{0: string, 1: ?string}> $periods */
function trackingPayload(int $taskId, string $status, array $periods, ?string $clientSessionId = null): array
{
    return [
        'client_session_id' => $clientSessionId ?? Str::uuid()->toString(),
        'task_id'           => $taskId,
        'started_at'        => $periods[0][0],
        'status'            => $status,
        'periods'           => array_map(
            fn(array $period): array => ['started_at' => $period[0], 'ended_at' => $period[1]],
            $periods
        ),
    ];
}

/** @return array<string, mixed> */
function recordedTrackingSession(Organization $organization, string $clientSessionId): array
{
    return $organization->run(
        fn(): array => (new TrackingSessionResource(
            TrackingSession::query()->forClientSession($clientSessionId)->firstOrFail()
        ))->resolve(request())
    );
}

test('a repeated upsert of the same client session converges on one row', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $running = trackingPayload($taskId, 'running', [
        ['2026-09-04T13:00:00Z', null],
    ], clientSessionId: $clientId);

    $created = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $running);
    $created->assertAccepted();

    $createdSessionId = recordedTrackingSession($organization, $clientId)['id'];

    $paused = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
    ], clientSessionId: $clientId);

    $updated = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $paused);
    $updated->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId))->toMatchArray(['id' => $createdSessionId, 'status' => 'paused']);

    $organization->run(function () use ($clientId): void {
        expect(TrackingSession::query()->count())->toBe(1)
            ->and(TrackingSessionPeriod::query()->count())->toBe(1)
            ->and(TrackingSession::query()->forClientSession($clientId)->exists())->toBeTrue();
    });
});

test('the duration excludes the pauses across several cycles', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ['2026-09-04T13:40:00Z', '2026-09-04T14:05:00Z'],
        ['2026-09-04T15:00:00Z', '2026-09-04T15:10:00Z'],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $payload['client_session_id'])['duration_seconds'])->toBe((25 + 25 + 10) * 60);
});

test('the open period of a running session does not count towards the duration', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ['2026-09-04T13:40:00Z', null],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $payload['client_session_id'])['duration_seconds'])->toBe(25 * 60);
});

test('an upsert resets the unsynced elapsed time accumulated by time reports', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $running = trackingPayload($taskId, 'running', [
        ['2026-09-04T13:00:00Z', null],
    ], clientSessionId: $clientId);

    $created = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $running);
    $created->assertAccepted();

    $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$clientId}/time",
        ['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()],
    )->assertAccepted();

    $organization->run(function () use ($clientId): void {
        expect(TrackingSession::query()->forClientSession($clientId)->first()->unsynced_elapsed_ms)->toBe(60000);
    });

    $paused = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
    ], clientSessionId: $clientId);

    $updated = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $paused);
    $updated->assertAccepted();

    $organization->run(function () use ($clientId): void {
        $session = TrackingSession::query()->forClientSession($clientId)->first();

        expect($session->unsynced_elapsed_ms)->toBe(0)
            ->and($session->duration_seconds)->toBe(25 * 60);
    });
});

test('a task that belongs to another tenant is rejected', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    trackingMemberOf($other, DefaultOrganizationRoles::MEMBER);

    $foreignTaskId = trackingTaskFor($other, $member);

    $organization->run(function (): void {
        Project::factory()->create();
    });

    $payload = trackingPayload($foreignTaskId, 'running', [['2026-09-04T13:00:00Z', null]]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('task_id');
});

test('a task in a project the caller does not belong to is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);

    $outsideTaskId = trackingTaskOutsideProjectsOf($organization);

    $payload = trackingPayload($outsideTaskId, 'running', [['2026-09-04T13:00:00Z', null]]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('task_id');
});

test('a task that is a Jira epic is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);

    $epicTaskId = $organization->run(function () use ($member): int {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $epic = JiraTask::factory()->epic()->for(JiraProject::factory()->linkedTo($project))->create();

        return Task::factory()->fromJira($epic)->create(['project_id' => $project->id])->id;
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), trackingPayload($epicTaskId, 'running', [['2026-09-04T13:00:00Z', null]]));

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('task_id');
});

test('a session on a task whose project was archived can still be updated', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $running = trackingPayload($taskId, 'running', [['2026-09-04T13:00:00Z', null]], clientSessionId: $clientId);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), $running)
        ->assertAccepted();

    $organization->run(function () use ($taskId): void {
        Project::query()->whereKey(Task::query()->whereKey($taskId)->value('project_id'))->first()?->archive();
    });

    $paused = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
    ], clientSessionId: $clientId);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $paused);

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId)['duration_seconds'])->toBe(25 * 60);
});

function archiveProjectOfTrackingTask(Organization $organization, int $taskId, ?string $archivedAt): void
{
    $organization->run(function () use ($taskId, $archivedAt): void {
        Project::query()
            ->whereKey(Task::query()->whereKey($taskId)->value('project_id'))
            ->firstOrFail()
            ->forceFill(['archived_at' => $archivedAt])
            ->save();
    });
}

/** @return array<int, string> */
function trackedEntryStarts(Organization $organization): array
{
    return $organization->run(fn(): array => TimeEntry::query()
        ->orderBy('started_at')
        ->pluck('started_at')
        ->map(fn(CarbonImmutable $startedAt): string => $startedAt->utc()->format('H:i'))
        ->all());
}

test('a resumed period that starts after the project was archived is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:20:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:20:00Z'],
            ['2026-09-04T14:00:00Z', null],
        ], clientSessionId: $clientId));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['project' => 'This project was archived. Time can no longer be tracked on it.']);
    expect(recordedTrackingSession($organization, $clientId))
        ->status->toBe('paused')
        ->duration_seconds->toBe(20 * 60)
        ->and(trackedEntryStarts($organization))->toBe(['13:00']);
});

test('an offline pause and resume after the archive keeps the time tracked before the archive', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:40:00Z'],
            ['2026-09-04T14:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['project' => 'This project was archived. Time can no longer be tracked on it.']);

    $session = recordedTrackingSession($organization, $clientId);

    expect($session)
        ->status->toBe('paused')
        ->duration_seconds->toBe(40 * 60)
        ->and($session['periods'])->toHaveCount(1)
        ->and(trackedEntryStarts($organization))->toBe(['13:00']);
});

test('periods stored before the archive guard existed are kept when a new period is blocked', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:20:00Z'],
            ['2026-09-04T13:40:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:20:00Z'],
            ['2026-09-04T13:40:00Z', '2026-09-04T13:50:00Z'],
            ['2026-09-04T14:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['project' => 'This project was archived. Time can no longer be tracked on it.']);

    expect(recordedTrackingSession($organization, $clientId))
        ->status->toBe('paused')
        ->duration_seconds->toBe(30 * 60)
        ->and(trackedEntryStarts($organization))->toBe(['13:00', '13:40']);
});

test('a new session on a task whose project was archived is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T14:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['project' => 'This project was archived. Time can no longer be tracked on it.']);

    $organization->run(function () use ($clientId): void {
        expect(TrackingSession::query()->forClientSession($clientId)->exists())->toBeFalse()
            ->and(TrackingSubmission::query()->where('client_session_id', $clientId)->exists())->toBeFalse();
    });
});

test('an archived project outside the caller projects is reported as an unavailable task', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskOutsideProjectsOf($organization);

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T14:00:00Z', null],
        ]));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('task_id');
    $response->assertJsonMissingValidationErrors('project');
});

test('a period that started before the archive keeps running and closes after it', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:50:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    expect(recordedTrackingSession($organization, $clientId)['duration_seconds'])->toBe(50 * 60);
});

test('periods that started before the archive are accepted when they sync after it', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:10:00Z'],
            ['2026-09-04T13:15:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    expect(recordedTrackingSession($organization, $clientId)['periods'])->toHaveCount(2);
});

test('a period that starts within the second the project was archived counts as before the archive', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:30:00.500Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:30:01.000Z', null],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['project' => 'This project was archived. Time can no longer be tracked on it.']);
});

test('a project restored after its archive accepts new sessions again', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    archiveProjectOfTrackingTask($organization, $taskId, '2026-09-04 13:30:00');
    archiveProjectOfTrackingTask($organization, $taskId, null);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T14:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    expect(recordedTrackingSession($organization, $clientId)['status'])->toBe('running');
});

test('a non-member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = trackingMemberOf(Organization::factory()->create());

    $payload = trackingPayload(1, 'running', [['2026-09-04T13:00:00Z', null]]);

    $this->withHeaders(tokenHeaderFor($outsider))
        ->postJson(trackingSessionsUrl($organization), $payload)
        ->assertStatus(403);

    $this->withHeaders(tokenHeaderFor($outsider))
        ->getJson(activeTrackingSessionUrl($organization))
        ->assertStatus(403);
});

test('a deactivated member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $payload = trackingPayload($taskId, 'running', [['2026-09-04T13:00:00Z', null]]);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), $payload)
        ->assertStatus(403);
});

test('an unknown organization slug is refused', function (): void {
    $member = trackingMemberOf(Organization::factory()->create());

    $payload = trackingPayload(1, 'running', [['2026-09-04T13:00:00Z', null]]);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl('not-a-real-slug'), $payload)
        ->assertStatus(404);

    $this->withHeaders(tokenHeaderFor($member))
        ->getJson(activeTrackingSessionUrl('not-a-real-slug'))
        ->assertStatus(404);
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $payload = trackingPayload(1, 'running', [['2026-09-04T13:00:00Z', null]]);

    $this->postJson(trackingSessionsUrl($organization), $payload)->assertStatus(401);
    $this->getJson(activeTrackingSessionUrl($organization))->assertStatus(401);
});

test('a session belonging to another member is refused with a not found', function (): void {
    $organization = Organization::factory()->create();
    $owner        = trackingMemberOf($organization);
    $intruder     = trackingMemberOf($organization);

    $ownerTaskId    = trackingTaskFor($organization, $owner);
    $intruderTaskId = trackingTaskFor($organization, $intruder);
    $clientId       = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($owner))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $ownerTaskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $clientId
        ))
        ->assertAccepted();

    $response = $this->withHeaders(tokenHeaderFor($intruder))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $intruderTaskId,
            'running',
            [['2026-09-04T14:00:00Z', null]],
            clientSessionId: $clientId
        ));

    $response->assertStatus(403);

    $organization->run(function () use ($clientId, $owner): void {
        expect(TrackingSession::query()->forClientSession($clientId)->firstOrFail()->user_id)->toBe($owner->id);
    });
});

test('a user id sent in the payload is ignored in favour of the token', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $colleague    = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [['2026-09-04T13:00:00Z', null]]);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), [...$payload, 'user_id' => $colleague->id]);

    $response->assertAccepted();

    $organization->run(function () use ($member): void {
        expect(TrackingSession::query()->firstOrFail()->user_id)->toBe($member->id);
    });
});

test('each period is projected into its own time entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ['2026-09-04T13:40:00Z', '2026-09-04T14:05:00Z'],
        ['2026-09-04T15:00:00Z', '2026-09-04T15:10:00Z'],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertAccepted();

    $periods = recordedTrackingSession($organization, $payload['client_session_id'])['periods'];
    $entries = $organization->run(fn() => TimeEntry::query()->orderBy('started_at')->get());

    expect($periods)->toHaveCount(3)
        ->and(array_column($periods, 'started_at'))->toBe([
            '2026-09-04T13:00:00.000Z',
            '2026-09-04T13:40:00.000Z',
            '2026-09-04T15:00:00.000Z',
        ])
        ->and(array_column($periods, 'time_entry_id'))->toBe($entries->pluck('id')->all())
        ->and(array_keys($periods[0]))->toBe(['started_at', 'time_entry_id']);
});

test('projecting a period into a new time entry raises no deprecation', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $actionFile   = (new ReflectionClass(UpsertTrackingSession::class))->getFileName();
    $deprecations = [];

    set_error_handler(function (int $level, string $message, string $file) use ($actionFile, &$deprecations): bool {
        if ($file === $actionFile) {
            $deprecations[] = $message;
        }

        return true;
    }, E_DEPRECATED | E_USER_DEPRECATED);

    try {
        $this->withHeaders(tokenHeaderFor($member))
            ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
                ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
            ]))
            ->assertAccepted();
    } finally {
        restore_error_handler();
    }

    expect($deprecations)->toBeEmpty();
});

test('the period reports the new entry when its previous one was deleted and the session is sent again', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
    ]);

    $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload)->assertAccepted();
    $firstId = recordedTrackingSession($organization, $payload['client_session_id'])['periods'][0]['time_entry_id'];

    $organization->run(fn() => TimeEntry::query()->findOrFail($firstId)->delete());

    $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload)->assertAccepted();

    expect(recordedTrackingSession($organization, $payload['client_session_id'])['periods'][0]['time_entry_id'])->not->toBeNull()->not->toBe($firstId);
});

test('overlapping periods are rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
        ['2026-09-04T13:20:00Z', '2026-09-04T13:50:00Z'],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.1.started_at');
});

test('periods out of chronological order are rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = [
        ...trackingPayload($taskId, 'paused', [
            ['2026-09-04T14:00:00Z', '2026-09-04T14:30:00Z'],
            ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
        ]),
        'started_at' => '2026-09-04T13:00:00Z',
    ];

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.1.started_at');
});

test('a period that starts before the session is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = [
        ...trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
        ]),
        'started_at' => '2026-09-04T14:00:00Z',
    ];

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.started_at');
});

test('a period that runs past the present is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $startedAt = trackingInstant(CarbonImmutable::now()->addHour());
    $endedAt   = trackingInstant(CarbonImmutable::now()->addHours(2));

    $payload = trackingPayload($taskId, 'paused', [[$startedAt, $endedAt]]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.started_at');
});

test('a period that ends before it starts is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:30:00Z', '2026-09-04T13:00:00Z'],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.ended_at');
});

test('an open period that is not the last one is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [
        ['2026-09-04T13:00:00Z', null],
        ['2026-09-04T14:00:00Z', null],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.ended_at');
});

test('a running session without an open period is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods');
});

test('a paused session with an open period is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', null],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods');
});

test('a session longer than twenty four hours is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T00:00:00Z', '2026-09-05T00:00:01Z'],
    ]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods');
});

test('a malformed timestamp is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [['next tuesday', null]]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.started_at');
});

test('a client session id that is not a uuid is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [['2026-09-04T13:00:00Z', null]], clientSessionId: 'not-a-uuid');

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('client_session_id');
});

test('an unknown status is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'sleeping', [['2026-09-04T13:00:00Z', null]]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('status');
});

test('the active endpoint returns null when the caller has no session', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(activeTrackingSessionUrl($organization));

    $response->assertOk();
    $response->assertExactJson(['session' => null]);
});

test('the active endpoint returns the running session of the caller', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $clientId
        ))
        ->assertAccepted();

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(activeTrackingSessionUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('session.client_session_id', $clientId);
    $response->assertJsonPath('session.status', 'running');

    $organization->run(function () use ($response): void {
        expect($response->json('session.time_entry_id'))->toBe(TimeEntry::query()->sole()->id);
    });
});

test('the active endpoint never returns another member session', function (): void {
    $organization    = Organization::factory()->create();
    $member          = trackingMemberOf($organization);
    $colleague       = trackingMemberOf($organization);
    $colleagueTaskId = trackingTaskFor($organization, $colleague);

    $this->withHeaders(tokenHeaderFor($colleague))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $colleagueTaskId,
            'running',
            [['2026-09-04T13:00:00Z', null]]
        ))
        ->assertAccepted();

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(activeTrackingSessionUrl($organization));

    $response->assertOk();
    $response->assertExactJson(['session' => null]);
});

test('a closed period is mirrored into a time entry the dashboard can aggregate', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);

    [$taskId, $projectId] = $organization->run(function () use ($member): array {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return [Task::factory()->create(['project_id' => $project->id])->id, $project->id];
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ]))
        ->assertAccepted();

    $organization->run(function () use ($member, $taskId, $projectId): void {
        $entry = TimeEntry::query()->sole();

        expect($entry->project_id)->toBe($projectId)
            ->and($entry->task_id)->toBe($taskId)
            ->and($entry->user_id)->toBe($member->id)
            ->and($entry->tracked_seconds)->toBe(25 * 60)
            ->and($entry->captured_seconds)->toBe(25 * 60)
            ->and($entry->started_at->toIso8601String())->toBe('2026-09-04T13:00:00+00:00')
            ->and($entry->ended_at->toIso8601String())->toBe('2026-09-04T13:25:00+00:00')
            ->and(TrackingSessionPeriod::query()->sole()->time_entry_id)->toBe($entry->id);
    });
});

test('an open period projects a time entry that stays open until the period closes', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $opened = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $clientId
        ));

    $opened->assertAccepted();

    $entryId = $organization->run(function (): int {
        $entry = TimeEntry::query()->sole();

        expect($entry->ended_at)->toBeNull()
            ->and($entry->tracked_seconds)->toBe(0)
            ->and($entry->captured_seconds)->toBe(0)
            ->and($entry->started_at->toIso8601String())->toBe('2026-09-04T13:00:00+00:00')
            ->and(TrackingSessionPeriod::query()->sole()->time_entry_id)->toBe($entry->id);

        return $entry->id;
    });

    expect(recordedTrackingSession($organization, $clientId)['time_entry_id'])->toBe($entryId);

    $closed = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'paused',
            [['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z']],
            clientSessionId: $clientId
        ));

    $closed->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId)['time_entry_id'])->toBeNull();

    $organization->run(function () use ($entryId): void {
        $entry = TimeEntry::query()->sole();

        expect($entry->id)->toBe($entryId)
            ->and($entry->tracked_seconds)->toBe(25 * 60)
            ->and($entry->ended_at?->toIso8601String())->toBe('2026-09-04T13:25:00+00:00');
    });
});

test('a screenshot captured during an open period keeps its entry once the period closes', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $opened = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $clientId
        ));

    $opened->assertAccepted();

    $entryId = recordedTrackingSession($organization, $clientId)['time_entry_id'];

    $screenshotId = $organization->run(fn(): int => Screenshot::factory()->create([
        'time_entry_id' => $entryId,
        'captured_at'   => '2026-09-04 13:10:00',
    ])->id);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'paused',
            [['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z']],
            clientSessionId: $clientId
        ))
        ->assertAccepted();

    $organization->run(function () use ($entryId, $screenshotId): void {
        expect(Screenshot::query()->whereKey($screenshotId)->value('time_entry_id'))->toBe($entryId)
            ->and(TimeEntry::query()->sole()->id)->toBe($entryId);
    });
});

test('a later upsert does not restore the seconds a discarded screenshot took away', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function () use ($member): void {
        new MonitoringSetting()
            ->forceFill([
                'scope_type'                     => MonitoringScope::Organization,
                'scope_id'                       => tenant()->getTenantKey(),
                'members_can_delete_screenshots' => true,
            ])
            ->save();

        $screenshot = Screenshot::factory()->create([
            'time_entry_id'    => TimeEntry::query()->sole()->id,
            'duration_seconds' => 10 * 60,
        ]);

        new DeleteScreencasts()->handle($member, $member, [$screenshot->id]);
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
            ['2026-09-04T13:40:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function (): void {
        $entry = TimeEntry::query()->orderBy('id')->firstOrFail();

        expect($entry->captured_seconds)->toBe(25 * 60)
            ->and($entry->tracked_seconds)->toBe(15 * 60);
    });
});

test('a later upsert counts a discarded multi-display capture once', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function (): void {
        $entryId = TimeEntry::query()->sole()->id;

        foreach ([0, 1] as $displayIndex) {
            Screenshot::factory()->deleted()->lasting(10 * 60)->create([
                'time_entry_id' => $entryId,
                'captured_at'   => '2026-09-04T13:10:00Z',
                'display_index' => $displayIndex,
            ]);
        }
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function (): void {
        $entry = TimeEntry::query()->sole();

        expect($entry->captured_seconds)->toBe(25 * 60)
            ->and($entry->tracked_seconds)->toBe(15 * 60);
    });
});
test('a screencast deleted while the timer runs comes off its time once the timer stops', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function () use ($member): void {
        new MonitoringSetting()
            ->forceFill([
                'scope_type'                     => MonitoringScope::Organization,
                'scope_id'                       => tenant()->getTenantKey(),
                'members_can_delete_screenshots' => true,
            ])
            ->save();

        $entry      = TimeEntry::query()->sole();
        $screenshot = Screenshot::factory()->lasting(5 * 60)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-04T13:10:00Z']);

        $result = new DeleteScreencasts()->handle($member, $member, [$screenshot->id]);

        expect($result['seconds'])->toBe(0)
            ->and($entry->fresh()->tracked_seconds)->toBe(0);
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(fn() => expect(TimeEntry::query()->sole()->tracked_seconds)->toBe(20 * 60));
});

test('undoing a delete after the timer stopped gives the screencast time back', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $screenshot = $organization->run(function () use ($member): Screenshot {
        new MonitoringSetting()
            ->forceFill([
                'scope_type'                     => MonitoringScope::Organization,
                'scope_id'                       => tenant()->getTenantKey(),
                'members_can_delete_screenshots' => true,
            ])
            ->save();

        $screenshot = Screenshot::factory()->lasting(5 * 60)->create(['time_entry_id' => TimeEntry::query()->sole()->id, 'captured_at' => '2026-09-04T13:10:00Z']);

        new DeleteScreencasts()->handle($member, $member, [$screenshot->id]);

        return $screenshot;
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(fn() => expect(TimeEntry::query()->sole()->tracked_seconds)->toBe(20 * 60));

    $organization->run(fn() => new RestoreScreencasts()->handle($member, $member, [$screenshot->id]));

    $organization->run(fn() => expect(TimeEntry::query()->sole()->tracked_seconds)->toBe(25 * 60));
});

test('the tracked total on the time entries matches the session duration', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ['2026-09-04T13:40:00Z', '2026-09-04T14:05:00Z'],
    ]);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), $payload)
        ->assertAccepted();

    $duration = recordedTrackingSession($organization, $payload['client_session_id'])['duration_seconds'];

    $organization->run(function () use ($duration): void {
        expect(TimeEntry::query()->count())->toBe(2)
            ->and((int) TimeEntry::query()->sum('tracked_seconds'))->toBe($duration);
    });
});

test('a repeated upsert reuses the same time entries instead of duplicating them', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
    ], clientSessionId: $clientId);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), $payload)
        ->assertAccepted();

    $firstIds = $organization->run(fn(): array => TimeEntry::query()->pluck('id')->all());

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), $payload)
        ->assertAccepted();

    $organization->run(function () use ($firstIds): void {
        expect(TimeEntry::query()->count())->toBe(1)
            ->and(TimeEntry::query()->pluck('id')->all())->toBe($firstIds);
    });
});

test('screenshots attached to a projected entry survive the next upsert', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $screenshotId = $organization->run(fn(): int => Screenshot::factory()->create([
        'time_entry_id' => TimeEntry::query()->sole()->id,
    ])->id);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
            ['2026-09-04T13:40:00Z', null],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function () use ($screenshotId): void {
        expect(Screenshot::query()->whereKey($screenshotId)->exists())->toBeTrue()
            ->and(TimeEntry::query()->count())->toBe(2)
            ->and(TimeEntry::query()->whereNull('ended_at')->count())->toBe(1);
    });
});

test('a period dropped from the payload takes its time entry with it', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
            ['2026-09-04T13:40:00Z', '2026-09-04T14:05:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function (): void {
        expect(TrackingSessionPeriod::query()->count())->toBe(1)
            ->and(TimeEntry::query()->count())->toBe(1)
            ->and(TimeEntry::query()->sole()->tracked_seconds)->toBe(25 * 60);
    });
});

/**
 * @param  array<int, int>  $durationsInMilliseconds
 * @return array<int, array{0: string, 1: ?string}>
 */
function trackingPeriodsOfMilliseconds(
    array $durationsInMilliseconds,
    string $startedAt = '2026-09-04T13:00:00.000Z',
    int $pauseSeconds = 3,
): array {
    $cursor  = CarbonImmutable::parse($startedAt);
    $periods = [];

    foreach ($durationsInMilliseconds as $milliseconds) {
        $endedAt   = $cursor->addMilliseconds($milliseconds);
        $periods[] = [trackingInstant($cursor), trackingInstant($endedAt)];
        $cursor    = $endedAt->addSeconds($pauseSeconds);
    }

    return $periods;
}

function trackingInstant(CarbonImmutable $instant): string
{
    return $instant->format('Y-m-d\TH:i:s.v\Z');
}

function expectTrackedTotalsToAgree(Organization $organization, string $clientSessionId, int $expectedSeconds): void
{
    $organization->run(function () use ($clientSessionId, $expectedSeconds): void {
        $session = TrackingSession::query()->forClientSession($clientSessionId)->firstOrFail();

        $trackedSeconds = (int) TimeEntry::query()
            ->whereIn('id', $session->periods()->whereNotNull('time_entry_id')->pluck('time_entry_id'))
            ->sum('tracked_seconds');

        expect($session->duration_seconds)->toBe($expectedSeconds)
            ->and($trackedSeconds)->toBe($expectedSeconds);
    });
}

/** @return array<int, int> */
function trackedSecondsInOrder(Organization $organization): array
{
    return $organization->run(fn(): array => array_map(
        'intval',
        TimeEntry::query()->orderBy('id')->pluck('tracked_seconds')->all()
    ));
}

test('the duration rounds the summed milliseconds instead of rounding each period on its own', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'paused',
            trackingPeriodsOfMilliseconds([1400, 1400]),
            clientSessionId: $clientId
        ));

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId)['duration_seconds'])->toBe(3);

    expectTrackedTotalsToAgree($organization, $clientId, 3);
    expect(trackedSecondsInOrder($organization))->toBe([1, 2]);
});

test('a session with many short pauses does not accumulate drift', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'paused',
            trackingPeriodsOfMilliseconds(array_fill(0, 12, 900)),
            clientSessionId: $clientId
        ));

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId)['duration_seconds'])->toBe(11);

    expectTrackedTotalsToAgree($organization, $clientId, 11);
});

test('repeated upserts across a start, pause and resume do not inflate the time entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();
    $headers      = tokenHeaderFor($member);

    [$first, $second] = trackingPeriodsOfMilliseconds([1400, 1400]);

    $upsert = fn(string $status, array $periods) => $this->withHeaders($headers)
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            $status,
            $periods,
            clientSessionId: $clientId
        ));

    $upsert('running', [[$first[0], null]])->assertAccepted();
    expectTrackedTotalsToAgree($organization, $clientId, 0);

    $upsert('paused', [$first])->assertAccepted();
    $upsert('paused', [$first])->assertAccepted();
    expectTrackedTotalsToAgree($organization, $clientId, 1);

    $entryIds = $organization->run(fn(): array => TimeEntry::query()->orderBy('id')->pluck('id')->all());

    $upsert('running', [$first, [$second[0], null]])->assertAccepted();
    expectTrackedTotalsToAgree($organization, $clientId, 1);

    $upsert('paused', [$first, $second])->assertAccepted();
    expectTrackedTotalsToAgree($organization, $clientId, 3);

    expect(trackedSecondsInOrder($organization))->toBe([1, 2]);

    $organization->run(function () use ($entryIds): void {
        expect(TimeEntry::query()->count())->toBe(2)
            ->and(TimeEntry::query()->orderBy('id')->limit(1)->pluck('id')->all())->toBe($entryIds);
    });
});

test('the session duration always equals the tracked seconds of its own time entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $periods = trackingPeriodsOfMilliseconds(
        [1200, 2700, 4900, 900, 3300, 5100],
        startedAt: '2026-09-04T13:00:00.250Z'
    );

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $taskId,
            'paused',
            $periods,
            clientSessionId: $clientId
        ));

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId)['duration_seconds'])->toBe(18);

    expectTrackedTotalsToAgree($organization, $clientId, 18);
    expect(trackedSecondsInOrder($organization))->toBe([1, 3, 5, 1, 3, 5]);

    $organization->run(function (): void {
        $entry = TimeEntry::query()->orderBy('id')->firstOrFail();

        expect($entry->started_at->format('H:i:s.v'))->toBe('13:00:00.250')
            ->and($entry->ended_at->format('H:i:s.v'))->toBe('13:00:01.450');

        $period = TrackingSessionPeriod::query()->orderBy('id')->firstOrFail();

        expect($period->started_at->format('H:i:s.v'))->toBe('13:00:00.250')
            ->and($period->ended_at?->format('H:i:s.v'))->toBe('13:00:01.450');
    });
});

test('switching task closes the entry left behind and opens one for the session taking over', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $leftTaskId   = trackingTaskFor($organization, $member);
    $takenTaskId  = trackingTaskFor($organization, $member);
    $leftId       = Str::uuid()->toString();
    $takenId      = Str::uuid()->toString();
    $headers      = tokenHeaderFor($member);

    $this->withHeaders($headers)
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $leftTaskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $leftId
        ))
        ->assertAccepted();

    $closed = $this->withHeaders($headers)
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $leftTaskId,
            'paused',
            [['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z']],
            clientSessionId: $leftId
        ));

    $closed->assertAccepted();
    expect(recordedTrackingSession($organization, $leftId)['time_entry_id'])->toBeNull();

    $opened = $this->withHeaders($headers)
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $takenTaskId,
            'running',
            [['2026-09-04T13:25:00Z', null]],
            clientSessionId: $takenId
        ));

    $opened->assertAccepted();

    $openEntryId = recordedTrackingSession($organization, $takenId)['time_entry_id'];

    $organization->run(function () use ($member, $leftTaskId, $takenTaskId, $openEntryId): void {
        $left = TimeEntry::query()->where('task_id', $leftTaskId)->sole();

        expect($left->ended_at?->toIso8601String())->toBe('2026-09-04T13:25:00+00:00')
            ->and($left->captured_seconds)->toBe(25 * 60)
            ->and($left->tracked_seconds)->toBe(25 * 60);

        $taken = TimeEntry::query()->where('task_id', $takenTaskId)->sole();

        expect($taken->id)->toBe($openEntryId)
            ->and($taken->ended_at)->toBeNull()
            ->and($taken->captured_seconds)->toBe(0)
            ->and($taken->tracked_seconds)->toBe(0)
            ->and($taken->started_at->toIso8601String())->toBe($left->ended_at->toIso8601String())
            ->and(TimeEntry::query()->where('user_id', $member->id)->whereNull('ended_at')->count())->toBe(1);
    });

    $active = $this->withHeaders($headers)->getJson(activeTrackingSessionUrl($organization));

    $active->assertOk();
    $active->assertJsonPath('session.client_session_id', $takenId);
    $active->assertJsonPath('session.task_id', $takenTaskId);
    $active->assertJsonPath('session.time_entry_id', $openEntryId);
});

test('a period that opens a moment ahead of the server clock is accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $startedAt = trackingInstant(CarbonImmutable::now()->addSeconds(2));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [[$startedAt, null]]));

    $response->assertAccepted();
});

test('a period that closes a moment ahead of the server clock is accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $startedAt = trackingInstant(CarbonImmutable::now()->subSeconds(3));
    $endedAt   = trackingInstant(CarbonImmutable::now()->addSeconds(2));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [[$startedAt, $endedAt]]));

    $response->assertAccepted();
});

test('a period that opens further ahead than the clock skew allowance is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $startedAt = trackingInstant(CarbonImmutable::now()->addSeconds(30));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'running', [[$startedAt, null]]));

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.started_at');
});

test('a period that closes further ahead than the clock skew allowance is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $startedAt = trackingInstant(CarbonImmutable::now()->subSeconds(3));
    $endedAt   = trackingInstant(CarbonImmutable::now()->addSeconds(30));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [[$startedAt, $endedAt]]));

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.ended_at');
});

/** @param array<int, string> $queries */
function selectsTouching(array $queries, string $table): int
{
    return count(array_filter(
        $queries,
        fn(string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, $table)
    ));
}

/** @param array<int, string> $queries */
function writesTouching(array $queries, string $table): int
{
    return count(array_filter(
        $queries,
        fn(string $sql): bool => (str_starts_with($sql, 'update') || str_starts_with($sql, 'insert'))
            && str_contains($sql, $table)
    ));
}

test('re-syncing a session reads the time entries in one query however many periods it carries', function (int $periodCount): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();
    $headers      = tokenHeaderFor($member);

    $periods = [];
    $cursor  = CarbonImmutable::parse('2026-09-04T13:00:00Z');

    for ($index = 0; $index < $periodCount; $index++) {
        $endedAt   = $cursor->addMinutes(10);
        $periods[] = [trackingInstant($cursor), trackingInstant($endedAt)];
        $cursor    = $endedAt->addMinutes(5);
    }

    $payload = trackingPayload($taskId, 'paused', $periods, clientSessionId: $clientId);

    $this->withHeaders($headers)->postJson(trackingSessionsUrl($organization), $payload)->assertAccepted();

    $queries = capturedQueries(function () use ($headers, $organization, $payload): void {
        $this->withHeaders($headers)->postJson(trackingSessionsUrl($organization), $payload)->assertAccepted();
    });

    expect(selectsTouching($queries, 'time_entries'))->toBe(1)
        ->and(selectsTouching($queries, 'screenshots'))->toBe(1);
})->with([
    'two periods'   => 2,
    'eight periods' => 8,
]);

test('re-syncing a session that has not changed writes nothing to the time entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();
    $headers      = tokenHeaderFor($member);

    $payload = trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
        ['2026-09-04T13:30:00Z', '2026-09-04T13:45:00Z'],
    ], clientSessionId: $clientId);

    $this->withHeaders($headers)->postJson(trackingSessionsUrl($organization), $payload)->assertAccepted();

    $queries = capturedQueries(function () use ($headers, $organization, $payload): void {
        $this->withHeaders($headers)->postJson(trackingSessionsUrl($organization), $payload)->assertAccepted();
    });

    expect(writesTouching($queries, 'time_entries'))->toBe(0)
        ->and(writesTouching($queries, 'tracking_session_periods'))->toBe(0);
});

test('the action never rewrites a session that belongs to another member', function (): void {
    $organization = Organization::factory()->create();
    $owner        = trackingMemberOf($organization);
    $intruder     = trackingMemberOf($organization);
    $ownerTaskId  = trackingTaskFor($organization, $owner);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($owner))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $ownerTaskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $clientId
        ))
        ->assertAccepted();

    $intruderTaskId = trackingTaskFor($organization, $intruder);

    $this->withHeaders(tokenHeaderFor($intruder))
        ->postJson(trackingSessionsUrl($organization), trackingPayload(
            $intruderTaskId,
            'running',
            [['2026-09-04T13:00:00Z', null]],
            clientSessionId: $clientId
        ))
        ->assertForbidden();

    $organization->run(function () use ($owner, $ownerTaskId, $clientId): void {
        $session = TrackingSession::query()->forClientSession($clientId)->sole();

        expect($session->user_id)->toBe($owner->id)
            ->and($session->task_id)->toBe($ownerTaskId);
    });
});

test('a timestamp without a time zone is rejected', function (string $instant): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);

    $payload = trackingPayload($taskId, 'running', [[$instant, null]]);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), $payload);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('periods.0.started_at');
})->with([
    'a bare date'          => '2026-09-04',
    'no zone at all'       => '2026-09-04T13:00:00',
    'a space separator'    => '2026-09-04 13:00:00Z',
    'an out of range hour' => '2026-09-04T25:00:00Z',
]);

test('a resync does not overwrite an entry the member adjusted by hand', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $adjustedEndedAt = CarbonImmutable::parse('2026-09-04T14:00:00Z');

    $organization->run(function () use ($adjustedEndedAt): void {
        $entry = TimeEntry::query()->sole();

        $entry->forceFill([
            'ended_at'             => $adjustedEndedAt,
            'tracked_seconds'      => 3600,
            'captured_seconds'     => 3600,
            'manually_adjusted_at' => now(),
        ])->save();
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function () use ($adjustedEndedAt): void {
        $entry = TimeEntry::query()->sole();

        expect($entry->ended_at->equalTo($adjustedEndedAt))->toBeTrue()
            ->and($entry->tracked_seconds)->toBe(3600);
    });
});

test('a resync does not delete an adjusted entry whose period is no longer submitted', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
            ['2026-09-04T14:00:00Z', '2026-09-04T14:30:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function (): void {
        TimeEntry::query()
            ->where('started_at', '2026-09-04 14:00:00.000')
            ->sole()
            ->forceFill(['manually_adjusted_at' => now()])
            ->save();
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
            ['2026-09-04T13:00:00Z', '2026-09-04T13:30:00Z'],
        ], clientSessionId: $clientId))
        ->assertAccepted();

    $organization->run(function (): void {
        expect(TimeEntry::query()->count())->toBe(2)
            ->and(TimeEntry::query()->whereNotNull('manually_adjusted_at')->exists())->toBeTrue();
    });
});

test('a session on a jira task that a sync retired is still accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = trackingMemberOf($organization);
    $taskId       = trackingTaskFor($organization, $member);
    $clientId     = Str::uuid()->toString();

    $organization->run(fn() => Task::query()->whereKey($taskId)->update(['is_from_jira' => true, 'jira_task_id' => null, 'jira_issue_id' => '10001']));

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(trackingSessionsUrl($organization), trackingPayload($taskId, 'paused', [
        ['2026-09-04T13:00:00Z', '2026-09-04T13:25:00Z'],
    ], clientSessionId: $clientId));

    $response->assertAccepted();
    expect(recordedTrackingSession($organization, $clientId)['duration_seconds'])->toBe(25 * 60);
});
