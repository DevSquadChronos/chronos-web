<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\Timebox;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function timeboxUrl(Organization | string $organization, int | string $taskId): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tasks/{$taskId}/timebox";
}

/**
 * Creates a task in a live project the member belongs to.
 *
 * @param array<string, mixed> $taskAttributes
 * @param array<string, mixed> $projectAttributes
 */
function timeboxableTaskFor(Organization $organization, User $member, array $taskAttributes = [], array $projectAttributes = []): Task
{
    return $organization->run(function () use ($member, $taskAttributes, $projectAttributes) {
        $project = Project::factory()->create($projectAttributes);

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return Task::factory()->create(['project_id' => $project->id, ...$taskAttributes]);
    });
}

/** @return array<string, mixed> */
function timeboxPayload(array $overrides = []): array
{
    return [
        'limit_seconds'     => 10800,
        'counts'            => 'today',
        'on_limit'          => 'notify',
        'warn_before_limit' => true,
        ...$overrides,
    ];
}

/** @return array<int, array<string, mixed>> */
function storedTimeboxes(): array
{
    return DB::table('timeboxes')
        ->orderBy('id')
        ->get()
        ->map(fn(object $timebox) => [
            'organization_id'   => (int) $timebox->organization_id,
            'user_id'           => (int) $timebox->user_id,
            'task_id'           => (int) $timebox->task_id,
            'limit_seconds'     => (int) $timebox->limit_seconds,
            'counts'            => $timebox->counts,
            'on_limit'          => $timebox->on_limit,
            'warn_before_limit' => (bool) $timebox->warn_before_limit,
            'warning_sent_on'   => $timebox->warning_sent_on,
            'limit_sent_on'     => $timebox->limit_sent_on,
        ])
        ->all();
}

test('setting a timebox stores it for the caller and returns it', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload([
        'on_limit' => 'notify_and_pause',
    ]));

    $response->assertCreated();
    $response->assertExactJson(['timebox' => [
        'task_id'           => $task->id,
        'limit_seconds'     => 10800,
        'counts'            => 'today',
        'on_limit'          => 'notify_and_pause',
        'pauses_timer'      => true,
        'warn_before_limit' => true,
        'warning_sent'      => false,
        'limit_sent'        => false,
    ]]);
    expect(storedTimeboxes())->toBe([[
        'organization_id'   => $organization->id,
        'user_id'           => $member->id,
        'task_id'           => $task->id,
        'limit_seconds'     => 10800,
        'counts'            => 'today',
        'on_limit'          => 'notify_and_pause',
        'warn_before_limit' => true,
        'warning_sent_on'   => null,
        'limit_sent_on'     => null,
    ]]);
});

test('an all time timebox without the warning is stored as chosen', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload([
        'limit_seconds'     => 5400,
        'counts'            => 'all_time',
        'warn_before_limit' => false,
    ]));

    $response->assertCreated();
    $response->assertJsonPath('timebox.counts', 'all_time')
        ->assertJsonPath('timebox.limit_seconds', 5400)
        ->assertJsonPath('timebox.warn_before_limit', false)
        ->assertJsonPath('timebox.pauses_timer', false);
});

test('a task cannot get a second timebox from the same member', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload())->assertCreated();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload([
        'limit_seconds' => 3600,
    ]));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['task_id' => 'This task already has a timebox.']);
    expect(array_column(storedTimeboxes(), 'limit_seconds'))->toBe([10800]);
});

test('a duplicate created at the same moment is refused, not a server error', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $concurrentInsertDone = false;

    Timebox::creating(function (Timebox $timebox) use (&$concurrentInsertDone, $organization): void {
        if ($concurrentInsertDone) {
            return;
        }

        $concurrentInsertDone = true;

        DB::table('timeboxes')->insert([
            'organization_id' => $organization->id,
            'user_id'         => $timebox->user_id,
            'task_id'         => $timebox->task_id,
            'limit_seconds'   => 3600,
            'counts'          => 'today',
            'on_limit'        => 'notify',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload());

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['task_id' => 'This task already has a timebox.']);
    expect(array_column(storedTimeboxes(), 'limit_seconds'))->toBe([3600]);
});

test('each member keeps their own timebox on the same task', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(fn() => DB::table('project_user')->insert([
        'organization_id' => $organization->id,
        'project_id'      => $task->project_id,
        'user_id'         => $colleague->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload())->assertCreated();
    $this->withHeaders(tokenHeaderFor($colleague))->postJson(timeboxUrl($organization, $task->id), timeboxPayload([
        'limit_seconds' => 3600,
    ]))->assertCreated();

    expect(array_map(fn(array $timebox) => [$timebox['user_id'], $timebox['limit_seconds']], storedTimeboxes()))
        ->toBe([[$member->id, 10800], [$colleague->id, 3600]]);
});

/**
 * @param array<string, mixed> $overrides  'missing' drops the field from the payload.
 * @return array<string, mixed>
 */
function invalidTimeboxPayload(array $overrides): array
{
    return array_filter(timeboxPayload($overrides), fn(mixed $value): bool => $value !== 'missing');
}

dataset('invalid timeboxes', [
    'no limit'                         => [['limit_seconds' => 'missing'], 'limit_seconds'],
    'a zero limit'                     => [['limit_seconds' => 0], 'limit_seconds'],
    'under a minute'                   => [['limit_seconds' => 59], 'limit_seconds'],
    'not a whole minute'               => [['limit_seconds' => 90], 'limit_seconds'],
    'not a number'                     => [['limit_seconds' => 'three hours'], 'limit_seconds'],
    'over a day for today'             => [['limit_seconds' => 86460], 'limit_seconds'],
    'over a thousand hours for all'    => [['limit_seconds' => 3_600_060, 'counts' => 'all_time'], 'limit_seconds'],
    'an unknown count mode'            => [['counts' => 'week'], 'counts'],
    'an unknown limit action'          => [['on_limit' => 'stop'], 'on_limit'],
    'no warning choice'                => [['warn_before_limit' => 'missing'], 'warn_before_limit'],
    'a warning choice that is no bool' => [['warn_before_limit' => 'sometimes'], 'warn_before_limit'],
]);

test('an invalid timebox is refused', function (array $overrides, string $field) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), invalidTimeboxPayload($overrides));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors($field);
    expect(storedTimeboxes())->toBe([]);
})->with('invalid timeboxes');

test('the largest limits are accepted', function (array $overrides) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(timeboxUrl($organization, $task->id), timeboxPayload($overrides))
        ->assertCreated();
})->with([
    'a full day for today'          => [['limit_seconds' => 86400]],
    'a thousand hours for all time' => [['limit_seconds' => 3_600_000, 'counts' => 'all_time']],
    'a single minute'               => [['limit_seconds' => 60]],
]);

test('sent dates in the body are ignored', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, $task->id), timeboxPayload([
        'warning_sent_on' => '2026-10-26',
        'limit_sent_on'   => '2026-10-26',
        'user_id'         => 999,
    ]))->assertCreated();

    expect(storedTimeboxes()[0])->toMatchArray([
        'user_id'         => $member->id,
        'warning_sent_on' => null,
        'limit_sent_on'   => null,
    ]);
});

test('a timebox cannot be set on a task the caller cannot see', function (Closure $makeTask) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = $makeTask($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(timeboxUrl($organization, $task->id), timeboxPayload())
        ->assertNotFound();

    expect(storedTimeboxes())->toBe([]);
})->with([
    'project the caller has not joined' => [fn(Organization $organization) => $organization->run(
        fn() => Task::factory()->create(['project_id' => Project::factory()->create()->id]),
    )],
    'archived project' => [fn(Organization $organization, User $member) => timeboxableTaskFor(
        $organization,
        $member,
        projectAttributes: ['archived_at' => now()],
    )],
    'ad-hoc task' => [fn(Organization $organization, User $member) => timeboxableTaskFor(
        $organization,
        $member,
        ['is_ad_hoc' => true],
    )],
    'task of another organization' => [function (Organization $organization, User $member) {
        $other = Organization::factory()->create();
        $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

        return timeboxableTaskFor($other, $member);
    }],
]);

test('an unknown task id is not found', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, 999_999), timeboxPayload())->assertNotFound();
    $this->withHeaders(tokenHeaderFor($member))->postJson(timeboxUrl($organization, 'abc'), timeboxPayload())->assertNotFound();

    expect(storedTimeboxes())->toBe([]);
});

test('a deactivated member is forbidden', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(timeboxUrl($organization, $task->id), timeboxPayload())
        ->assertForbidden();

    expect(storedTimeboxes())->toBe([]);
});

test('an unauthenticated request is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $this->postJson(timeboxUrl($organization, $task->id), timeboxPayload())->assertUnauthorized();

    expect(storedTimeboxes())->toBe([]);
});

test('editing a timebox replaces its settings and arms its notifications again', function (array $overrides) {
    $this->travelTo(Carbon::parse('2026-10-26 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(fn() => Timebox::factory()->warningSentOn('2026-10-26')->limitSentOn('2026-10-26')->create([
        'user_id'       => $member->id,
        'task_id'       => $task->id,
        'limit_seconds' => 7200,
    ]));

    $payload  = timeboxPayload(['limit_seconds' => 7200, ...$overrides]);
    $response = $this->withHeaders(tokenHeaderFor($member))->patchJson(timeboxUrl($organization, $task->id), $payload);

    $response->assertOk();
    $response->assertJsonPath('timebox.limit_seconds', $payload['limit_seconds'])
        ->assertJsonPath('timebox.on_limit', $payload['on_limit'])
        ->assertJsonPath('timebox.warning_sent', false)
        ->assertJsonPath('timebox.limit_sent', false);
    expect(storedTimeboxes())->toHaveCount(1)
        ->and(storedTimeboxes()[0])->toMatchArray([
            'limit_seconds'   => $payload['limit_seconds'],
            'on_limit'        => $payload['on_limit'],
            'warning_sent_on' => null,
            'limit_sent_on'   => null,
        ]);
})->with([
    'a longer limit'        => [['limit_seconds' => 10800]],
    'only the limit action' => [['on_limit' => 'notify_and_pause']],
]);

test('an invalid edit is refused and leaves the timebox untouched', function (array $overrides, string $field) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(fn() => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id, 'limit_seconds' => 7200]));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->patchJson(timeboxUrl($organization, $task->id), invalidTimeboxPayload($overrides));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors($field);
    expect(array_column(storedTimeboxes(), 'limit_seconds'))->toBe([7200]);
})->with('invalid timeboxes');

test('removing a timebox deletes it', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(fn() => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]));

    $this->withHeaders(tokenHeaderFor($member))->deleteJson(timeboxUrl($organization, $task->id))->assertNoContent();

    expect(storedTimeboxes())->toBe([]);
});

test('a task without a timebox of the caller has nothing to edit or remove', function (string $method) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->json($method, timeboxUrl($organization, $task->id), timeboxPayload())
        ->assertNotFound();
})->with(['edit' => ['PATCH'], 'remove' => ['DELETE']]);

test('a member cannot edit or remove a colleague timebox', function (string $method) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(function () use ($organization, $task, $colleague, $member) {
        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $task->project_id,
            'user_id'         => $colleague->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id, 'limit_seconds' => 7200]);
    });

    $before = storedTimeboxes();

    $this->withHeaders(tokenHeaderFor($colleague))
        ->json($method, timeboxUrl($organization, $task->id), timeboxPayload(['limit_seconds' => 60]))
        ->assertNotFound();

    expect(storedTimeboxes())->toBe($before);
})->with(['edit' => ['PATCH'], 'remove' => ['DELETE']]);

test('editing or removing on a task the caller cannot see is not found', function (string $method) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member, projectAttributes: ['archived_at' => now()]);

    $organization->run(fn() => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]));

    $before = storedTimeboxes();

    $this->withHeaders(tokenHeaderFor($member))
        ->json($method, timeboxUrl($organization, $task->id), timeboxPayload())
        ->assertNotFound();

    expect(storedTimeboxes())->toBe($before);
})->with(['edit' => ['PATCH'], 'remove' => ['DELETE']]);

test('a deactivated member can neither edit nor remove', function (string $method) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(fn() => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]));
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))
        ->json($method, timeboxUrl($organization, $task->id), timeboxPayload())
        ->assertForbidden();

    expect(storedTimeboxes())->toHaveCount(1);
})->with(['edit' => ['PATCH'], 'remove' => ['DELETE']]);

test('a timebox goes away with its task or its member', function (string $deleted) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = timeboxableTaskFor($organization, $member);

    $organization->run(fn() => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]));

    $deleted === 'task'
        ? $organization->run(fn() => $task->delete())
        : $member->delete();

    expect(storedTimeboxes())->toBe([]);
})->with(['task' => ['task'], 'member' => ['member']]);
