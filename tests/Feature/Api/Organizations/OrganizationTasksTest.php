<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\Timebox;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** @param array<string, string> $query */
function organizationTasksUrl(Organization | string $organization, array $query = []): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;
    $url  = "/api/organizations/{$slug}/tasks";

    return $query === [] ? $url : $url . '?' . http_build_query($query);
}

/** @return array<string, string> */
function memberDayWindow(Carbon $localMidnight, string $timezone = 'America/Sao_Paulo'): array
{
    $from = $localMidnight->copy()->shiftTimezone($timezone);

    return [
        'from' => $from->copy()->utc()->format('Y-m-d\TH:i:s.v\Z'),
        'to'   => $from->copy()->addDay()->subMillisecond()->utc()->format('Y-m-d\TH:i:s.v\Z'),
    ];
}

function joinProject(Project $project, User $user): void
{
    DB::table('project_user')->insert([
        'organization_id' => $project->organization_id,
        'project_id'      => $project->id,
        'user_id'         => $user->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
}

test('every task in the projects the caller belongs to is returned', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Retry queue']);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Webhook retries']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(3, 'tasks');
    expect($response->json('tasks.*.title'))->toBe(['Offline sync', 'Retry queue', 'Webhook retries'])
        ->and($response->json('tasks.*.project.name'))->toBe(['Mobile App', 'Mobile App', 'Mobile App']);
});

test('tasks in a project the caller does not belong to are excluded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $joined  = Project::factory()->create(['name' => 'Mobile App']);
        $outside = Project::factory()->create(['name' => 'Atlas Core']);

        joinProject($joined, $member);

        Task::factory()->create(['project_id' => $joined->id, 'title' => 'Offline sync']);
        Task::factory()->create(['project_id' => $outside->id, 'title' => 'Token refresh']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(1, 'tasks');
    $response->assertJsonPath('tasks.0.title', 'Offline sync');
});

test('tasks in an archived project are excluded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $live     = Project::factory()->create(['name' => 'Mobile App']);
        $archived = Project::factory()->archived()->create(['name' => 'Legacy Portal']);

        joinProject($live, $member);
        joinProject($archived, $member);

        Task::factory()->create(['project_id' => $live->id, 'title' => 'Offline sync']);
        Task::factory()->create(['project_id' => $archived->id, 'title' => 'Decommission']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(1, 'tasks');
    $response->assertJsonPath('tasks.0.title', 'Offline sync');
});

test('tasks are ordered by project name then task title', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $mobile = Project::factory()->create(['name' => 'Mobile App']);
        $atlas  = Project::factory()->create(['name' => 'Atlas Core']);

        joinProject($mobile, $member);
        joinProject($atlas, $member);

        Task::factory()->create(['project_id' => $mobile->id, 'title' => 'Retry queue']);
        Task::factory()->create(['project_id' => $mobile->id, 'title' => 'Offline sync']);
        Task::factory()->create(['project_id' => $atlas->id, 'title' => 'Token refresh']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.*.title'))->toBe(['Token refresh', 'Offline sync', 'Retry queue'])
        ->and($response->json('tasks.*.project.name'))->toBe(['Atlas Core', 'Mobile App', 'Mobile App']);
});

test('a task exposes only its id, title, project and requester', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$taskId, $projectId] = $organization->run(function () use ($member) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create([
            'project_id'     => $project->id,
            'title'          => 'Offline sync',
            'description'    => 'Sensitive internal notes',
            'jira_issue_id'  => '10001',
            'jira_issue_key' => 'DTT-1',
        ]);

        return [$task->id, $project->id];
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertExactJson([
        'tasks' => [
            [
                'id'                       => $taskId,
                'title'                    => 'Offline sync',
                'jira_key'                 => null,
                'project'                  => ['id' => $projectId, 'name' => 'Mobile App'],
                'tracked_seconds_today'    => 0,
                'tracked_seconds_all_time' => 0,
                'pinned_today'             => false,
                'requested_by'             => null,
                'timebox'                  => null,
                'calendar_event_id'        => null,
            ],
        ],
    ]);
});

test('a member who belongs to no project receives an empty list', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function (): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertExactJson(['tasks' => []]);
});

test('a member of another organization is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $organization->run(function () use ($outsider): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $outsider);

        Task::factory()->create(['project_id' => $project->id]);
    });

    $response = $this->withHeaders(tokenHeaderFor($outsider))->getJson(organizationTasksUrl($organization));

    $response->assertStatus(403);
});

test('a deactivated member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertStatus(403);
});

test('an unknown organization slug is refused', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl('not-a-real-slug'));

    $response->assertStatus(404);
});

test('an unauthenticated request is refused before the organization is resolved', function (): void {
    $organization = Organization::factory()->create();

    $response = $this->getJson(organizationTasksUrl($organization));

    $response->assertStatus(401);
});

test('an unknown slug leaks neither the slug nor the query that resolved it', function (): void {
    $outsider = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($outsider))->getJson(organizationTasksUrl('not-a-real-slug'));

    $response->assertStatus(404);
    expect($response->getContent())->not->toContain('not-a-real-slug')
        ->and($response->getContent())->not->toContain('No query results');
});

test('a refused request never queries the tenant tasks table', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $organization->run(function () use ($outsider): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $outsider);

        Task::factory()->create(['project_id' => $project->id]);
    });

    $queries = capturedQueries(function () use ($outsider, $organization): void {
        $this->withHeaders(tokenHeaderFor($outsider))
            ->getJson(organizationTasksUrl($organization))
            ->assertStatus(403);
    });

    expect(queriesTouching($queries, 'tasks'))->toBe(0);
});

function taskTimeEntry(Project $project, Task $task, User $user, string $startedAt, int $seconds): void
{
    $start = Carbon::parse($startedAt);

    TimeEntry::factory()->forUser($user->id)->create([
        'project_id'       => $project->id,
        'task_id'          => $task->id,
        'started_at'       => $start,
        'ended_at'         => $start->copy()->addSeconds($seconds),
        'captured_seconds' => $seconds,
        'tracked_seconds'  => $seconds,
    ]);
}

test('the tracked seconds of the caller on a task inside the window are summed', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);

        taskTimeEntry($project, $task, $member, '2026-09-08T12:00:00Z', 900);
        taskTimeEntry($project, $task, $member, '2026-09-08T15:30:00Z', 1500);
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.tracked_seconds_today', 2400);
});

test('time the caller logged outside the window is ignored', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);

        taskTimeEntry($project, $task, $member, '2026-09-08T02:00:00Z', 600);
        taskTimeEntry($project, $task, $member, '2026-09-08T12:00:00Z', 900);
        taskTimeEntry($project, $task, $member, '2026-09-09T04:00:00Z', 1200);
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.tracked_seconds_today', 900);
});

test('late evening work belongs to the day the member is living, not the day in utc', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);

        taskTimeEntry($project, $task, $member, '2026-09-09T00:30:00Z', 1800);
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.tracked_seconds_today', 1800);
});

test('time another member logged on the same task is never counted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $organization->run(function () use ($member, $colleague): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);
        joinProject($project, $colleague);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'title'      => 'Offline sync',
        ]);

        taskTimeEntry($project, $task, $colleague, '2026-09-08T12:00:00Z', 3600);
        taskTimeEntry($project, $task, $member, '2026-09-08T14:00:00Z', 300);
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.tracked_seconds_today', 300);
});

test('a task the caller logged no time on inside the window reports zero', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $tracked = Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Retry queue']);

        taskTimeEntry($project, $tracked, $member, '2026-09-08T12:00:00Z', 1200);
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    expect($response->json('tasks.*.tracked_seconds_today'))->toBe([1200, 0]);
});

test('a listing asked for without a window reports zero and never reads the time entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);

        taskTimeEntry($project, $task, $member, '2026-09-08T12:00:00Z', 1200);
    });

    $queries = capturedQueries(function () use ($member, $organization): void {
        $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

        $response->assertOk();
        $response->assertJsonPath('tasks.0.tracked_seconds_today', 0);
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(0);
});

test('the whole listing still costs a single query however many tasks carry time', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        foreach (['Offline sync', 'Retry queue', 'Token refresh'] as $index => $title) {
            $task = Task::factory()->create(['project_id' => $project->id, 'title' => $title]);

            taskTimeEntry($project, $task, $member, '2026-09-08T12:00:00Z', 600 * ($index + 1));
        }
    });

    $window = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));

    $queries = capturedQueries(function () use ($member, $organization, $window): void {
        $response = $this->withHeaders(tokenHeaderFor($member))
            ->getJson(organizationTasksUrl($organization, $window));

        $response->assertOk();
        expect($response->json('tasks.*.tracked_seconds_today'))->toBe([600, 1200, 1800]);
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(1)
        ->and(queriesTouching($queries, 'tasks'))->toBe(1);
});

test('the fields the tracker already reads are untouched when a window is given', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$taskId, $projectId] = $organization->run(function () use ($member) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create([
            'project_id'  => $project->id,
            'title'       => 'Offline sync',
            'description' => 'Sensitive internal notes',
        ]);

        taskTimeEntry($project, $task, $member, '2026-09-08T12:00:00Z', 1200);

        return [$task->id, $project->id];
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    $response->assertExactJson([
        'tasks' => [
            [
                'id'                       => $taskId,
                'title'                    => 'Offline sync',
                'jira_key'                 => null,
                'project'                  => ['id' => $projectId, 'name' => 'Mobile App'],
                'tracked_seconds_today'    => 1200,
                'tracked_seconds_all_time' => 1200,
                'pinned_today'             => false,
                'requested_by'             => null,
                'timebox'                  => null,
                'calendar_event_id'        => null,
            ],
        ],
    ]);
});

test('an invalid window is refused', function (array $window, string $field): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertStatus(422);
    $response->assertJsonValidationErrors($field);
})->with([
    'only from'               => [['from' => '2026-09-08T03:00:00.000Z'], 'to'],
    'only to'                 => [['to' => '2026-09-09T02:59:59.999Z'], 'from'],
    'not a timestamp'         => [['from' => 'yesterday', 'to' => 'today'], 'from'],
    'a bare date'             => [['from' => '2026-09-08', 'to' => '2026-09-09'], 'from'],
    'ending before it starts' => [['from' => '2026-09-09T03:00:00.000Z', 'to' => '2026-09-08T03:00:00.000Z'], 'to'],
    'ending where it starts'  => [['from' => '2026-09-08T03:00:00.000Z', 'to' => '2026-09-08T03:00:00.000Z'], 'to'],
    'wider than 48 hours'     => [['from' => '2026-09-01T03:00:00.000Z', 'to' => '2026-09-08T03:00:00.000Z'], 'to'],
]);

test('an entry still open contributes nothing until the period that owns it closes', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);

        taskTimeEntry($project, $task, $member, '2026-09-08T12:00:00Z', 900);

        TimeEntry::factory()->forUser($member->id)->open()->create([
            'project_id' => $project->id,
            'task_id'    => $task->id,
            'started_at' => Carbon::parse('2026-09-08T14:00:00Z'),
        ]);
    });

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.tracked_seconds_today', 900);
});

test('a task carries the member who requested it', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $requester    = activeMemberOf($organization);

    $requester->update(['name' => 'Tracy Black', 'avatar' => 'https://example.test/tracy.png']);

    $organization->run(function () use ($member, $requester): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        Task::factory()->create([
            'project_id'           => $project->id,
            'title'                => 'Offline sync',
            'requested_by_user_id' => $requester->id,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.requested_by.id', $requester->id);
    $response->assertJsonPath('tasks.0.requested_by.name', 'Tracy Black');
    $response->assertJsonPath('tasks.0.requested_by.avatar', 'https://example.test/tracy.png');
});

test('a task nobody requested carries a null requester', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create();

        joinProject($project, $member);

        Task::factory()->create(['project_id' => $project->id, 'requested_by_user_id' => null]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.0'))->toHaveKey('requested_by')
        ->and($response->json('tasks.0.requested_by'))->toBeNull();
});

test('a requester who no longer exists leaves the task without one', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $requester    = activeMemberOf($organization);
    $requesterId  = $requester->id;

    $organization->run(function () use ($member, $requesterId): void {
        $project = Project::factory()->create();

        joinProject($project, $member);

        Task::factory()->create([
            'project_id'           => $project->id,
            'requested_by_user_id' => $requesterId,
        ]);
    });

    $requester->forceDelete();

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.0'))->toHaveKey('requested_by')
        ->and($response->json('tasks.0.requested_by'))->toBeNull();
});

test('the requesters of many tasks are resolved without a query per task', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $requester    = activeMemberOf($organization);

    $organization->run(function () use ($member, $requester): void {
        $project = Project::factory()->create();

        joinProject($project, $member);

        Task::factory()->count(5)->create([
            'project_id'           => $project->id,
            'requested_by_user_id' => $requester->id,
        ]);
    });

    $queries = capturedQueries(function () use ($member, $organization): void {
        $this->withHeaders(tokenHeaderFor($member))
            ->getJson(organizationTasksUrl($organization))
            ->assertOk();
    });

    expect(queriesTouching($queries, 'from `users`'))->toBeLessThanOrEqual(2);
});

test('a one-off task created from the Edit Time page is not listed', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create();
        joinProject($project, $member);

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Planned work']);
        Task::factory()->adHoc()->create(['project_id' => $project->id, 'title' => 'One-off work']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(1, 'tasks');
    $response->assertJsonPath('tasks.0.title', 'Planned work');
});

/**
 * Creates the Offline sync and Retry queue tasks in a project the member joined.
 *
 * @return array{0: Project, 1: Task, 2: Task}
 */
function pinScenarioFor(Organization $organization, User $member): array
{
    return $organization->run(function () use ($member) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        return [
            $project,
            Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']),
            Task::factory()->create(['project_id' => $project->id, 'title' => 'Retry queue']),
        ];
    });
}

function pinTaskOn(Organization $organization, Task $task, User $user, string $day): void
{
    $organization->run(fn() => TaskPin::factory()->onDay($day)->create([
        'user_id' => $user->id,
        'task_id' => $task->id,
    ]));
}

test('only the task the caller pinned today is flagged as pinned', function (): void {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [, $offlineSync] = pinScenarioFor($organization, $member);

    pinTaskOn($organization, $offlineSync, $member, '2026-10-12');

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.*.title'))->toBe(['Offline sync', 'Retry queue'])
        ->and($response->json('tasks.*.pinned_today'))->toBe([true, false]);
});

test('a colleague pin does not mark the task as pinned for the caller', function (): void {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    [, $offlineSync] = pinScenarioFor($organization, $member);

    pinTaskOn($organization, $offlineSync, $colleague, '2026-10-12');

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.*.pinned_today'))->toBe([false, false]);
});

test('pinned and tracked time are reported side by side so the app can place each task', function (): void {
    $this->travelTo(Carbon::parse('2026-09-08 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $organization->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $member = activeMemberOf($organization);
    $member->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();

    [$project, $offlineSync, $retryQueue] = pinScenarioFor($organization, $member);

    $organization->run(fn() => Task::factory()->create(['project_id' => $project->id, 'title' => 'Token refresh']));

    $organization->run(function () use ($project, $offlineSync, $retryQueue, $member): void {
        taskTimeEntry($project, $offlineSync, $member, '2026-09-08T12:00:00Z', 900);
        taskTimeEntry($project, $retryQueue, $member, '2026-09-08T13:00:00Z', 600);
    });

    pinTaskOn($organization, $offlineSync, $member, '2026-09-08');

    $window   = memberDayWindow(Carbon::parse('2026-09-08 00:00:00'));
    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization, $window));

    $response->assertOk();
    expect(collect($response->json('tasks'))->mapWithKeys(fn(array $task) => [
        $task['title'] => [$task['pinned_today'], $task['tracked_seconds_today']],
    ])->all())->toBe([
        'Offline sync'  => [true, 900],
        'Retry queue'   => [false, 600],
        'Token refresh' => [false, 0],
    ]);
});

test('a pin from a previous day is not reported as pinned', function (): void {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$project, $offlineSync] = pinScenarioFor($organization, $member);

    $organization->run(fn() => taskTimeEntry($project, $offlineSync, $member, '2026-10-11T12:00:00Z', 900));

    pinTaskOn($organization, $offlineSync, $member, '2026-10-11');

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.*.pinned_today'))->toBe([false, false])
        ->and((int) TimeEntry::query()->withoutGlobalScopes()->sum('tracked_seconds'))->toBe(900);
});

test('a pin lasts until local midnight of the organization, not utc midnight', function (): void {
    $organization = Organization::factory()->create();
    $organization->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $member = activeMemberOf($organization);
    $member->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();

    [, $offlineSync] = pinScenarioFor($organization, $member);

    $this->travelTo(Carbon::parse('2026-10-12 23:30:00', 'America/Sao_Paulo'));
    $this->withHeaders(tokenHeaderFor($member))->putJson("/api/organizations/{$organization->slug}/tasks/{$offlineSync->id}/pin")->assertOk();

    $this->travelTo(Carbon::parse('2026-10-12 23:59:00', 'America/Sao_Paulo'));
    $beforeMidnight = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $this->travelTo(Carbon::parse('2026-10-13 00:05:00', 'America/Sao_Paulo'));
    $afterMidnight = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    expect($beforeMidnight->json('tasks.0.pinned_today'))->toBeTrue()
        ->and($afterMidnight->json('tasks.0.pinned_today'))->toBeFalse();
});

/**
 * A member on "Design system audit", with a colleague on the same project.
 *
 * @return array{0: Project, 1: Task, 2: User}
 */
function timeboxScenarioFor(Organization $organization, User $member): array
{
    $colleague = activeMemberOf($organization);

    return $organization->run(function () use ($member, $colleague) {
        $project = Project::factory()->create(['name' => 'Website']);

        joinProject($project, $member);
        joinProject($project, $colleague);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Design system audit']);

        return [$project, $task, $colleague];
    });
}

test('a task without a timebox reports none', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    timeboxScenarioFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(organizationTasksUrl($organization, memberDayWindow(Carbon::parse('2026-10-26 00:00:00'))));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.timebox', null);
});

test('a today timebox reports the time tracked today against its limit', function (int $limitSeconds, int $remainingSeconds): void {
    $this->travelTo(Carbon::parse('2026-10-26 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$project, $task] = timeboxScenarioFor($organization, $member);

    $organization->run(function () use ($project, $task, $member, $limitSeconds): void {
        taskTimeEntry($project, $task, $member, '2026-10-26T12:00:00Z', 3600);
        taskTimeEntry($project, $task, $member, '2026-10-26T14:00:00Z', 2760);
        taskTimeEntry($project, $task, $member, '2026-10-25T14:00:00Z', 5000);

        Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id, 'limit_seconds' => $limitSeconds]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(organizationTasksUrl($organization, memberDayWindow(Carbon::parse('2026-10-26 00:00:00'))));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.timebox', [
        'task_id'           => $task->id,
        'limit_seconds'     => $limitSeconds,
        'counts'            => 'today',
        'on_limit'          => 'notify',
        'pauses_timer'      => false,
        'warn_before_limit' => true,
        'warning_sent'      => false,
        'limit_sent'        => false,
        'tracked_seconds'   => 6360,
        'remaining_seconds' => $remainingSeconds,
    ]);
})->with([
    '3h with 1h 46m tracked leaves 1h 14m'   => [10800, 4440],
    '1h 30m with 1h 46m tracked is 16m over' => [5400, -960],
]);

test('an all time timebox counts every entry of the caller and none of a colleague', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$project, $task, $colleague] = timeboxScenarioFor($organization, $member);

    $organization->run(function () use ($project, $task, $member, $colleague): void {
        taskTimeEntry($project, $task, $member, '2026-10-20T12:00:00Z', 7200);
        taskTimeEntry($project, $task, $member, '2026-10-26T12:00:00Z', 1800);
        taskTimeEntry($project, $task, $colleague, '2026-10-26T13:00:00Z', 9000);

        Timebox::factory()->allTime()->create(['user_id' => $member->id, 'task_id' => $task->id, 'limit_seconds' => 36000]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(organizationTasksUrl($organization, memberDayWindow(Carbon::parse('2026-10-26 00:00:00'))));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.tracked_seconds_today', 1800)
        ->assertJsonPath('tasks.0.tracked_seconds_all_time', 9000)
        ->assertJsonPath('tasks.0.timebox.counts', 'all_time')
        ->assertJsonPath('tasks.0.timebox.tracked_seconds', 9000)
        ->assertJsonPath('tasks.0.timebox.remaining_seconds', 27000);
});

test('a today timebox starts again from zero on the next day', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$project, $task] = timeboxScenarioFor($organization, $member);

    $organization->run(function () use ($project, $task, $member): void {
        taskTimeEntry($project, $task, $member, '2026-10-26T12:00:00Z', 6360);

        Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id, 'limit_seconds' => 10800]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(organizationTasksUrl($organization, memberDayWindow(Carbon::parse('2026-10-27 00:00:00'))));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.timebox.tracked_seconds', 0)
        ->assertJsonPath('tasks.0.timebox.remaining_seconds', 10800);
});

test('a colleague timebox on the same task is never reported to the caller', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [, $task, $colleague] = timeboxScenarioFor($organization, $member);

    $organization->run(fn() => Timebox::factory()->create(['user_id' => $colleague->id, 'task_id' => $task->id]));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(organizationTasksUrl($organization, memberDayWindow(Carbon::parse('2026-10-26 00:00:00'))));

    $response->assertOk();
    $response->assertJsonPath('tasks.0.timebox', null);
});

test('without a window a timebox is reported without tracked time and the time entries are never read', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$project, $task] = timeboxScenarioFor($organization, $member);

    $organization->run(function () use ($project, $task, $member): void {
        taskTimeEntry($project, $task, $member, '2026-10-26T12:00:00Z', 1200);

        Timebox::factory()->allTime()->create(['user_id' => $member->id, 'task_id' => $task->id]);
    });

    $queries = capturedQueries(function () use ($member, $organization): void {
        $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

        $response->assertOk();
        $response->assertJsonPath('tasks.0.tracked_seconds_all_time', 0)
            ->assertJsonPath('tasks.0.timebox.counts', 'all_time')
            ->assertJsonPath('tasks.0.timebox.tracked_seconds', null)
            ->assertJsonPath('tasks.0.timebox.remaining_seconds', null);
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(0);
});

test('the timeboxes of many tasks are read in a single query', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create();

        joinProject($project, $member);

        Task::factory()->count(4)->create(['project_id' => $project->id])
            ->each(fn(Task $task) => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]));
    });

    $queries = capturedQueries(function () use ($member, $organization): void {
        $response = $this->withHeaders(tokenHeaderFor($member))
            ->getJson(organizationTasksUrl($organization, memberDayWindow(Carbon::parse('2026-10-26 00:00:00'))));

        $response->assertOk();
        expect(array_filter($response->json('tasks.*.timebox')))->toHaveCount(4);
    });

    expect(queriesTouching($queries, 'from `timeboxes`'))->toBe(1);
});

test('live jira tasks are listed with their key, retired, unlinked and archived ones are not', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project  = Project::factory()->create(['name' => 'Mobile App']);
        $archived = Project::factory()->archived()->create(['name' => 'Old App']);

        joinProject($project, $member);
        joinProject($archived, $member);

        $connection       = JiraConnection::factory()->create();
        $jiraTask         = JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($project))->create(['key' => 'MOB-1', 'name' => 'Login screen']);
        $archivedJiraTask = JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($archived))->create();
        JiraTask::factory()->for(JiraProject::factory()->for($connection))->create(['name' => 'Unlinked issue']);

        Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);
        Task::factory()->fromJira($archivedJiraTask)->create(['project_id' => $archived->id]);
        Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'title' => 'Done issue']);
        Task::factory()->fromJira(JiraTask::factory()->for($jiraTask->jiraProject)->completed()->create())->create(['project_id' => $project->id, 'title' => 'Closed issue']);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.*.title'))->toBe(['Login screen', 'Offline sync'])
        ->and($response->json('tasks.*.jira_key'))->toBe(['MOB-1', null]);
});

test('a task requester carries the uploaded icon instead of the google photo', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $requester    = activeMemberOf($organization);
    giveUploadedIcon($requester);

    $organization->run(function () use ($member, $requester): void {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        Task::factory()->create([
            'project_id'           => $project->id,
            'title'                => 'Offline sync',
            'requested_by_user_id' => $requester->id,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expectUploadedIcon($response->json('tasks.0.requested_by.avatar'));
});
