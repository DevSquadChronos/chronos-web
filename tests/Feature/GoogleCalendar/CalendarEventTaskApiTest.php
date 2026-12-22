<?php

declare(strict_types = 1);

use App\Models\GoogleCalendarConnection;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

const STANDUP_EVENT_ID = '7kq0abc_20261106T123000Z';

beforeEach(function (): void {
    Http::preventStrayRequests();

    $this->travelTo(CarbonImmutable::parse('2026-11-06T15:00:00Z'));
});

function calendarEventTaskUrl(Organization $organization, string $eventId = STANDUP_EVENT_ID): string
{
    return route('api.organizations.calendar.events.task.store', ['organization' => $organization->slug, 'eventId' => $eventId]);
}

function googleCalendarEventUrl(string $eventId = STANDUP_EVENT_ID): string
{
    return "https://www.googleapis.com/calendar/v3/calendars/primary/events/{$eventId}";
}

/** @param array<string, mixed> $overrides */
function fakeGoogleCalendarEvent(string $summary = 'Daily standup', array $overrides = [], string $eventId = STANDUP_EVENT_ID): void
{
    Http::fake([googleCalendarEventUrl($eventId) => Http::response([
        'id'      => $eventId,
        'status'  => 'confirmed',
        'summary' => $summary,
        'start'   => ['dateTime' => '2026-11-06T09:30:00-03:00'],
        'end'     => ['dateTime' => '2026-11-06T09:45:00-03:00'],
        ...$overrides,
    ])]);
}

function calendarConnectedMemberOf(Organization $organization): User
{
    $member = activeMemberOf($organization);

    GoogleCalendarConnection::factory()->create(['user_id' => $member->id, 'access_token' => 'fresh-access']);

    return $member;
}

function joinCalendarTestProject(Project $project, User $user): void
{
    DB::table('project_user')->insert([
        'organization_id' => $project->organization_id,
        'project_id'      => $project->id,
        'user_id'         => $user->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
}

/** @param array<string, mixed> $attributes */
function calendarEventTaskOf(Project $calendarProject, User $owner, array $attributes = []): Task
{
    return Task::factory()->create([
        'project_id'        => $calendarProject->id,
        'user_id'           => $owner->id,
        'calendar_event_id' => Str::random(26),
        ...$attributes,
    ]);
}

test('an event becomes a task of the organization google calendar project', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);

    fakeGoogleCalendarEvent();

    $response = postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member));

    [$task, $project] = $organization->run(fn() => [Task::query()->sole(), Project::query()->sole()]);

    $response->assertCreated()->assertExactJson(['task' => [
        'id'                       => $task->id,
        'title'                    => 'Daily standup',
        'jira_key'                 => null,
        'project'                  => ['id' => $project->id, 'name' => 'Google Calendar'],
        'tracked_seconds_today'    => 0,
        'tracked_seconds_all_time' => 0,
        'requested_by'             => null,
        'pinned_today'             => false,
        'calendar_event_id'        => STANDUP_EVENT_ID,
        'timebox'                  => null,
    ]]);

    expect($project->is_calendar)->toBeTrue()
        ->and($task->user_id)->toBe($member->id);

    Http::assertSent(fn(Request $request) => $request->method() === 'GET'
        && $request->url() === googleCalendarEventUrl()
        && $request->hasHeader('Authorization', 'Bearer fresh-access'));
});

test('asking again returns the same task with what was pinned, tracked and timeboxed', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);
    $headers      = tokenHeaderFor($member);

    fakeGoogleCalendarEvent();

    $taskId = postJson(calendarEventTaskUrl($organization), [], $headers)->assertCreated()->json('task.id');

    putJson(route('api.organizations.tasks.pin', ['organization' => $organization->slug, 'taskId' => $taskId]), [], $headers)->assertOk();

    postJson(route('api.organizations.tasks.timebox.store', ['organization' => $organization->slug, 'taskId' => $taskId]), [
        'limit_seconds'     => 3600,
        'counts'            => 'all_time',
        'on_limit'          => 'notify',
        'warn_before_limit' => true,
    ], $headers)->assertCreated();

    $organization->run(function () use ($member, $taskId): void {
        $projectId = Task::query()->findOrFail($taskId)->project_id;

        foreach ([now()->subHours(2), now()->subDay()] as $startedAt) {
            TimeEntry::factory()->forUser($member->id)->create([
                'project_id'       => $projectId,
                'task_id'          => $taskId,
                'started_at'       => $startedAt,
                'ended_at'         => $startedAt->copy()->addMinutes(10),
                'captured_seconds' => 600,
                'tracked_seconds'  => 600,
            ]);
        }
    });

    postJson(calendarEventTaskUrl($organization), [], $headers)
        ->assertOk()
        ->assertJsonPath('task.id', $taskId)
        ->assertJsonPath('task.pinned_today', true)
        ->assertJsonPath('task.tracked_seconds_today', 600)
        ->assertJsonPath('task.tracked_seconds_all_time', 1200)
        ->assertJsonPath('task.timebox.limit_seconds', 3600)
        ->assertJsonPath('task.timebox.remaining_seconds', 2400);

    $organization->run(function (): void {
        expect(Task::query()->count())->toBe(1)
            ->and(Project::query()->count())->toBe(1);
    });
});

test('the event task reports pinned and tracked today on the utc day, whatever the organization and member timezones', function (): void {
    $organization = Organization::factory()->create();
    $organization->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $member = calendarConnectedMemberOf($organization);
    $member->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();
    $headers = tokenHeaderFor($member);

    fakeGoogleCalendarEvent();

    $taskId = postJson(calendarEventTaskUrl($organization), [], $headers)->assertCreated()->json('task.id');

    putJson(route('api.organizations.tasks.pin', ['organization' => $organization->slug, 'taskId' => $taskId]), [], $headers)->assertOk();

    $organization->run(function () use ($member, $taskId): void {
        $projectId = Task::query()->findOrFail($taskId)->project_id;

        foreach (['2026-11-06T13:00:00Z' => 600, '2026-11-06T02:00:00Z' => 300] as $startedAt => $seconds) {
            TimeEntry::factory()->forUser($member->id)->create([
                'project_id'       => $projectId,
                'task_id'          => $taskId,
                'started_at'       => CarbonImmutable::parse($startedAt),
                'ended_at'         => CarbonImmutable::parse($startedAt)->addSeconds($seconds),
                'captured_seconds' => $seconds,
                'tracked_seconds'  => $seconds,
            ]);
        }
    });

    postJson(calendarEventTaskUrl($organization), [], $headers)
        ->assertOk()
        ->assertJsonPath('task.pinned_today', true)
        ->assertJsonPath('task.tracked_seconds_today', 900)
        ->assertJsonPath('task.tracked_seconds_all_time', 900);

    expect(DB::table('task_pins')->pluck('pinned_on')->map(fn($day): string => (string) $day)->all())->toBe(['2026-11-06']);
});

test('colleagues attending the same meeting each get a task of their own', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);
    $colleague    = calendarConnectedMemberOf($organization);

    fakeGoogleCalendarEvent();

    $memberTaskId    = postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))->assertCreated()->json('task.id');
    $colleagueTaskId = postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($colleague))->assertCreated()->json('task.id');

    expect($colleagueTaskId)->not->toBe($memberTaskId)
        ->and($organization->run(fn() => Task::query()->orderBy('id')->pluck('user_id')->all()))->toBe([$member->id, $colleague->id]);
});

test('the same event becomes a separate task in each organization of the member', function (): void {
    $organization      = Organization::factory()->create();
    $otherOrganization = Organization::factory()->create();
    $member            = calendarConnectedMemberOf($organization);
    $headers           = tokenHeaderFor($member);

    $otherOrganization->users()->attach($member, ['role_id' => $otherOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    fakeGoogleCalendarEvent();

    $task      = postJson(calendarEventTaskUrl($organization), [], $headers)->assertCreated()->json('task');
    $otherTask = postJson(calendarEventTaskUrl($otherOrganization), [], $headers)->assertCreated()->json('task');

    expect($otherTask['id'])->not->toBe($task['id'])
        ->and($otherTask['project']['id'])->not->toBe($task['project']['id'])
        ->and($otherOrganization->run(fn() => [Task::query()->sole()->id, Project::query()->sole()->id]))->toBe([$otherTask['id'], $otherTask['project']['id']]);
});

test('a long event name is cut to fit the task title', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);

    fakeGoogleCalendarEvent(str_repeat('é', 300));

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))
        ->assertCreated()
        ->assertJsonPath('task.title', str_repeat('é', 255));
});

test('a user project named Google Calendar is never reused', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);
    $userProject  = $organization->run(fn() => Project::factory()->create(['name' => 'Google Calendar']));

    fakeGoogleCalendarEvent();

    $projectId = postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))
        ->assertCreated()
        ->json('task.project.id');

    expect($projectId)->not->toBe($userProject->id)
        ->and($organization->run(fn() => Project::query()->findOrFail($projectId)->is_calendar))->toBeTrue();
});

test('a member without a calendar connection is told to connect it and google is not called', function (): void {
    $organization = Organization::factory()->create();

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor(activeMemberOf($organization)))
        ->assertConflict()
        ->assertJsonStructure(['message']);

    Http::assertNothingSent();
});

test('revoked google access drops the connection and is reported as not connected', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);

    Http::fake([googleCalendarEventUrl() => Http::response(['error' => ['code' => 401]], 401)]);

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))->assertConflict();

    expect(GoogleCalendarConnection::query()->count())->toBe(0)
        ->and($organization->run(fn() => Task::query()->count()))->toBe(0);
});

test('an event the member does not have in their calendar is not found', function (int $status, array $overrides): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);

    $status === 200
        ? fakeGoogleCalendarEvent(overrides: $overrides)
        : Http::fake([googleCalendarEventUrl() => Http::response(['error' => ['code' => $status]], $status)]);

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))->assertNotFound();

    $organization->run(function (): void {
        expect(Task::query()->count())->toBe(0)
            ->and(Project::query()->count())->toBe(0);
    });
})->with([
    'missing'   => [404, []],
    'deleted'   => [410, []],
    'cancelled' => [200, ['status' => 'cancelled']],
    'declined'  => [200, ['attendees' => [['email' => 'me@example.com', 'self' => true, 'responseStatus' => 'declined']]]],
]);

test('an unreachable google is reported as unavailable', function (): void {
    $organization = Organization::factory()->create();
    $member       = calendarConnectedMemberOf($organization);

    Http::fake([googleCalendarEventUrl() => Http::response([], 500)]);

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))->assertServiceUnavailable();

    expect(GoogleCalendarConnection::query()->count())->toBe(1);
});

test('a user outside the organization is forbidden and google is not called', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = calendarConnectedMemberOf(Organization::factory()->create());

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($outsider))->assertForbidden();

    Http::assertNothingSent();
});

test('the task list carries only the caller own event tasks of the last 45 days', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $organization->run(function () use ($member, $colleague): void {
        $project = Project::factory()->create(['name' => 'Atlas']);
        joinCalendarTestProject($project, $member);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync', 'created_at' => now()->subDays(100)]);

        $calendarProject = Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);

        calendarEventTaskOf($calendarProject, $member, ['title' => 'Daily standup', 'calendar_event_id' => STANDUP_EVENT_ID, 'created_at' => now()->subDays(44)]);
        calendarEventTaskOf($calendarProject, $member, ['title' => 'Old retro', 'created_at' => now()->subDays(46)]);
        calendarEventTaskOf($calendarProject, $colleague, ['title' => 'Colleague one on one']);
    });

    $tasks = getJson(route('api.organizations.tasks.index', ['organization' => $organization->slug]), tokenHeaderFor($member))
        ->assertOk()
        ->json('tasks');

    expect(array_column($tasks, 'title'))->toBe(['Offline sync', 'Daily standup'])
        ->and(array_column($tasks, 'calendar_event_id'))->toBe([null, STANDUP_EVENT_ID])
        ->and($tasks[1]['project']['name'])->toBe('Google Calendar');
});

test('the projects list never offers the google calendar project', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create(['name' => 'Atlas']);
        joinCalendarTestProject($project, $member);
        joinCalendarTestProject(Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]), $member);

        return $project;
    });

    getJson(route('api.organizations.projects.index', ['organization' => $organization->slug]), tokenHeaderFor($member))
        ->assertOk()
        ->assertExactJson(['projects' => [['id' => $project->id, 'name' => 'Atlas']]]);
});

test('time tracked on an event task is recorded on the google calendar project', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $headers      = tokenHeaderFor($member);

    $task = $organization->run(fn() => calendarEventTaskOf(
        Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]),
        $member,
    ));

    postJson(route('api.organizations.tracking.sessions.upsert', ['organization' => $organization->slug]), [
        'client_session_id' => Str::uuid()->toString(),
        'task_id'           => $task->id,
        'started_at'        => '2026-11-06T13:00:00Z',
        'status'            => 'paused',
        'periods'           => [['started_at' => '2026-11-06T13:00:00Z', 'ended_at' => '2026-11-06T13:30:00Z']],
    ], $headers)->assertAccepted();

    expect($organization->run(fn() => TimeEntry::query()->sole()->project_id))->toBe($task->project_id);

    getJson(route('api.organizations.time-entries.index', [
        'organization' => $organization->slug,
        'from'         => '2026-11-06T00:00:00.000Z',
        'to'           => '2026-11-07T00:00:00.000Z',
    ]), $headers)
        ->assertOk()
        ->assertJsonPath('entries.0.project.name', 'Google Calendar')
        ->assertJsonPath('entries.0.task.id', $task->id);
});

test('a colleague can neither pin nor track someone else event task', function (): void {
    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $headers      = tokenHeaderFor($colleague);

    $task = $organization->run(function () use ($owner, $colleague) {
        $calendarProject = Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);
        joinCalendarTestProject($calendarProject, $colleague);

        return calendarEventTaskOf($calendarProject, $owner);
    });

    putJson(route('api.organizations.tasks.pin', ['organization' => $organization->slug, 'taskId' => $task->id]), [], $headers)
        ->assertNotFound();

    postJson(route('api.organizations.tracking.sessions.upsert', ['organization' => $organization->slug]), [
        'client_session_id' => Str::uuid()->toString(),
        'task_id'           => $task->id,
        'started_at'        => '2026-11-06T13:00:00Z',
        'status'            => 'paused',
        'periods'           => [['started_at' => '2026-11-06T13:00:00Z', 'ended_at' => '2026-11-06T13:30:00Z']],
    ], $headers)->assertUnprocessable()->assertJsonValidationErrors('task_id');
});

test('an event google answers without a body creates no task', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $member       = calendarConnectedMemberOf($organization);

    Http::fake([googleCalendarEventUrl() => Http::response('')]);

    postJson(calendarEventTaskUrl($organization), [], tokenHeaderFor($member))->assertServiceUnavailable();

    expect($organization->run(fn() => Task::query()->count()))->toBe(0);
});
