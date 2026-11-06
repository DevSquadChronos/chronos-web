<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function storeTaskUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tasks";
}

/**
 * Creates a project the member belongs to.
 *
 * @param array<string, mixed> $attributes
 */
function liveProjectFor(Organization $organization, User $member, array $attributes = []): Project
{
    $project = $organization->run(fn() => Project::factory()->create($attributes));

    attachToProject($organization, $project, $member);

    return $project;
}

function expectNothingCreated(): void
{
    expect(DB::table('tasks')->count())->toBe(0)
        ->and(DB::table('task_user')->count())->toBe(0)
        ->and(DB::table('task_pins')->count())->toBe(0);
}

test('creating a task returns it as a pinned task list row', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member, ['name' => 'Chronos']);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Write release notes',
        'project_id' => $project->id,
    ]);

    $task = Task::query()->withoutGlobalScopes()->sole();

    $response->assertCreated();
    $response->assertExactJson(['task' => [
        'id'                       => $task->id,
        'title'                    => 'Write release notes',
        'project'                  => ['id' => $project->id, 'name' => 'Chronos'],
        'tracked_seconds_today'    => 0,
        'tracked_seconds_all_time' => 0,
        'pinned_today'             => true,
        'requested_by'             => ['id' => $member->id, 'name' => $member->name, 'avatar' => $member->avatar],
        'timebox'                  => null,
    ]]);
});

test('the created task is a regular custom task requested by the caller', function (array $extra, ?string $expectedDescription) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Pair on onboarding bug',
        'project_id' => $project->id,
        ...$extra,
    ])->assertCreated();

    $task = Task::query()->withoutGlobalScopes()->sole();

    expect($task->organization_id)->toBe($organization->id)
        ->and($task->project_id)->toBe($project->id)
        ->and($task->title)->toBe('Pair on onboarding bug')
        ->and($task->description)->toBe($expectedDescription)
        ->and($task->requested_by_user_id)->toBe($member->id)
        ->and($task->jira_issue_id)->toBeNull()
        ->and($task->jira_issue_key)->toBeNull()
        ->and($task->is_ad_hoc)->toBeFalse();
})->with([
    'with a description'    => [['description' => 'Repro on staging first'], 'Repro on staging first'],
    'without a description' => [[], null],
]);

test('client supplied ownership and jira fields are ignored', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'                => 'Sneaky task',
        'project_id'           => $project->id,
        'requested_by_user_id' => $colleague->id,
        'jira_issue_id'        => '10001',
        'jira_issue_key'       => 'DTT-1',
        'is_ad_hoc'            => true,
    ])->assertCreated();

    $task = Task::query()->withoutGlobalScopes()->sole();

    expect($task->requested_by_user_id)->toBe($member->id)
        ->and($task->jira_issue_id)->toBeNull()
        ->and($task->jira_issue_key)->toBeNull()
        ->and($task->is_ad_hoc)->toBeFalse();
});

test('the created task is pinned to the local day of the caller', function (?string $timezone, string $expectedDay) {
    $this->travelTo(Carbon::parse('2026-10-13 02:30:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $member->forceFill(['timezone' => $timezone])->save();
    $project = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Late night task',
        'project_id' => $project->id,
    ])->assertCreated();

    $task = Task::query()->withoutGlobalScopes()->sole();
    $pin  = DB::table('task_pins')->sole();

    expect((int) $pin->user_id)->toBe($member->id)
        ->and((int) $pin->task_id)->toBe($task->id)
        ->and((int) $pin->organization_id)->toBe($organization->id)
        ->and((string) $pin->pinned_on)->toBe($expectedDay);
})->with([
    'sao paulo, still the previous evening' => ['America/Sao_Paulo', '2026-10-12'],
    'no timezone falls back to utc'         => [null, '2026-10-13'],
]);

test('assign to me decides whether the caller is the assignee', function (array $extra, array $expectedAssignees) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Assigned or not',
        'project_id' => $project->id,
        ...$extra,
    ])->assertCreated();

    $assignees = DB::table('task_user')->pluck('user_id')->map(fn(mixed $id) => (int) $id)->all();

    expect($assignees)->toBe($expectedAssignees === [] ? [] : [$member->id])
        ->and(DB::table('task_pins')->count())->toBe(1);
})->with([
    'missing defaults to on' => [[], ['caller']],
    'on'                     => [['assign_to_me' => true], ['caller']],
    'off'                    => [['assign_to_me' => false], []],
]);

test('the created task shows up in the task list, pinned only on its creation day', function () {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Listed task',
        'project_id' => $project->id,
    ])->assertCreated();

    $this->withHeaders(tokenHeaderFor($member))->getJson(storeTaskUrl($organization))
        ->assertOk()
        ->assertJsonPath('tasks.0.title', 'Listed task')
        ->assertJsonPath('tasks.0.pinned_today', true);

    $this->travelTo(Carbon::parse('2026-10-13 15:00:00', 'UTC'));

    $this->withHeaders(tokenHeaderFor($member))->getJson(storeTaskUrl($organization))
        ->assertOk()
        ->assertJsonCount(1, 'tasks')
        ->assertJsonPath('tasks.0.title', 'Listed task')
        ->assertJsonPath('tasks.0.pinned_today', false);
});

test('the created task appears in the admin project task list', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Visible to admins',
        'project_id' => $project->id,
    ])->assertCreated();

    $titles = $organization->run(fn() => Task::query()->forProjectTasksListing($project)->pluck('title')->all());

    expect($titles)->toBe(['Visible to admins']);
});

test('the name is trimmed before saving', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => '  Fix bug  ',
        'project_id' => $project->id,
    ])->assertCreated()->assertJsonPath('task.title', 'Fix bug');

    expect(Task::query()->withoutGlobalScopes()->sole()->title)->toBe('Fix bug');
});

test('duplicate names in the same project are allowed', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    foreach ([1, 2] as $attempt) {
        $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
            'title'      => 'Same name',
            'project_id' => $project->id,
        ])->assertCreated();
    }

    expect(DB::table('tasks')->where('title', 'Same name')->count())->toBe(2);
});

test('a custom task can be created in a project with jira tasks', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $organization->run(fn() => Task::factory()->create([
        'project_id'     => $project->id,
        'jira_issue_id'  => '10001',
        'jira_issue_key' => 'DTT-1',
    ]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Not in Jira',
        'project_id' => $project->id,
    ])->assertCreated();

    $created = DB::table('tasks')->where('title', 'Not in Jira')->sole();

    expect($created->jira_issue_id)->toBeNull();
});

test('creating a task never touches logged time or a running session', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $organization->run(function () use ($member, $project) {
        $task = Task::factory()->create(['project_id' => $project->id]);

        TimeEntry::factory()->forUser($member->id)->create([
            'project_id' => $project->id,
            'task_id'    => $task->id,
        ]);

        TrackingSession::factory()->startedBy($member)->create(['task_id' => $task->id]);
    });

    $entriesBefore  = DB::table('time_entries')->get()->toArray();
    $sessionsBefore = DB::table('tracking_sessions')->get()->toArray();

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Side task',
        'project_id' => $project->id,
    ])->assertCreated();

    expect(DB::table('time_entries')->get()->toArray())->toEqual($entriesBefore)
        ->and(DB::table('tracking_sessions')->get()->toArray())->toEqual($sessionsBefore);
});

test('a failed pin leaves no task or assignment behind', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    TaskPin::creating(fn() => throw new RuntimeException('Pin storage unavailable.'));

    $this->withoutExceptionHandling();

    expect(fn() => $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Doomed task',
        'project_id' => $project->id,
    ]))->toThrow(RuntimeException::class, 'Pin storage unavailable.');

    expectNothingCreated();
});

test('invalid input is rejected and nothing is created', function (Closure $payload, string $field) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        storeTaskUrl($organization),
        $payload($project, $organization, $member),
    );

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors([$field]);
    expectNothingCreated();
})->with([
    'missing title'            => [fn(Project $project) => ['project_id' => $project->id], 'title'],
    'empty title'              => [fn(Project $project) => ['title' => '', 'project_id' => $project->id], 'title'],
    'whitespace title'         => [fn(Project $project) => ['title' => '   ', 'project_id' => $project->id], 'title'],
    'title too long'           => [fn(Project $project) => ['title' => str_repeat('a', 256), 'project_id' => $project->id], 'title'],
    'title not a string'       => [fn(Project $project) => ['title' => ['nope'], 'project_id' => $project->id], 'title'],
    'description too long'     => [fn(Project $project) => ['title' => 'Task', 'description' => str_repeat('a', 1001), 'project_id' => $project->id], 'description'],
    'description not a string' => [fn(Project $project) => ['title' => 'Task', 'description' => ['nope'], 'project_id' => $project->id], 'description'],
    'missing project'          => [fn() => ['title' => 'Task'], 'project_id'],
    'project not an integer'   => [fn() => ['title' => 'Task', 'project_id' => 'abc'], 'project_id'],
    'assign to me not boolean' => [fn(Project $project) => ['title' => 'Task', 'project_id' => $project->id, 'assign_to_me' => 'maybe'], 'assign_to_me'],
]);

test('a project the caller cannot use is rejected with the same message', function (Closure $makeProjectId) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Task',
        'project_id' => $makeProjectId($organization, $member),
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['project_id' => 'The selected project is not available.']);
    expectNothingCreated();
})->with([
    'nonexistent project'               => [fn() => 999_999],
    'archived project'                  => [fn(Organization $organization, User $member) => liveProjectFor($organization, $member, ['archived_at' => now()])->id],
    'project the caller has not joined' => [fn(Organization $organization) => $organization->run(fn() => Project::factory()->create())->id],
]);

test('a deactivated member is forbidden', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl($organization), [
        'title'      => 'Task',
        'project_id' => $project->id,
    ])->assertForbidden();

    expectNothingCreated();
});

test('an unauthenticated request is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->postJson(storeTaskUrl($organization), [
        'title'      => 'Task',
        'project_id' => $project->id,
    ])->assertUnauthorized();

    expectNothingCreated();
});

test('an unknown organization slug is not found', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = liveProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(storeTaskUrl('not-a-real-slug'), [
        'title'      => 'Task',
        'project_id' => $project->id,
    ])->assertNotFound();

    expectNothingCreated();
});
