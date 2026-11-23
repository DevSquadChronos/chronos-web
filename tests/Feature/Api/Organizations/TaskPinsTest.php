<?php

declare(strict_types = 1);

use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function taskPinUrl(Organization | string $organization, int | string $taskId): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tasks/{$taskId}/pin";
}

/**
 * Creates a task in a live project the member belongs to.
 *
 * @param array<string, mixed> $taskAttributes
 * @param array<string, mixed> $projectAttributes
 */
function pinnableTaskFor(Organization $organization, User $member, array $taskAttributes = [], array $projectAttributes = []): Task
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

/** @return array<int, array{user_id: int, task_id: int, organization_id: int, pinned_on: string}> */
function storedTaskPins(): array
{
    return DB::table('task_pins')
        ->orderBy('id')
        ->get(['user_id', 'task_id', 'organization_id', 'pinned_on'])
        ->map(fn(object $pin) => [
            'user_id'         => (int) $pin->user_id,
            'task_id'         => (int) $pin->task_id,
            'organization_id' => (int) $pin->organization_id,
            'pinned_on'       => (string) $pin->pinned_on,
        ])
        ->all();
}

test('pinning a task stores it for the caller on their current day', function (): void {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id));

    $response->assertOk();
    $response->assertExactJson(['task_id' => $task->id, 'pinned_today' => true]);
    expect(storedTaskPins())->toBe([[
        'user_id'         => $member->id,
        'task_id'         => $task->id,
        'organization_id' => $organization->id,
        'pinned_on'       => '2026-10-12',
    ]]);
});

test('pinning a task twice keeps a single pin', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();
    $response = $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id));

    $response->assertOk();
    $response->assertExactJson(['task_id' => $task->id, 'pinned_today' => true]);
    expect(storedTaskPins())->toHaveCount(1);
});

test('unpinning a task removes the pin', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();
    $response = $this->withHeaders(tokenHeaderFor($member))->deleteJson(taskPinUrl($organization, $task->id));

    $response->assertOk();
    $response->assertExactJson(['task_id' => $task->id, 'pinned_today' => false]);
    expect(storedTaskPins())->toBeEmpty();
});

test('unpinning a task that is not pinned succeeds without changes', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->deleteJson(taskPinUrl($organization, $task->id));

    $response->assertOk();
    $response->assertExactJson(['task_id' => $task->id, 'pinned_today' => false]);
    expect(storedTaskPins())->toBeEmpty();
});

test('unpinning only removes the pin of the current day', function (): void {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $organization->run(fn() => TaskPin::factory()->onDay('2026-10-11')->create([
        'user_id' => $member->id,
        'task_id' => $task->id,
    ]));

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();
    $this->withHeaders(tokenHeaderFor($member))->deleteJson(taskPinUrl($organization, $task->id))->assertOk();

    expect(array_column(storedTaskPins(), 'pinned_on'))->toBe(['2026-10-11']);
});

test('jira and custom tasks are pinned the same way', function (array $taskAttributes): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member, $taskAttributes);

    $response = $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id));

    $response->assertOk();
    $response->assertJsonPath('pinned_today', true);
    expect(storedTaskPins())->toHaveCount(1);
})->with([
    'jira task'   => [['jira_issue_id' => '10001', 'jira_issue_key' => 'DTT-1']],
    'custom task' => [['jira_issue_id' => null, 'jira_issue_key' => null]],
]);

test('pinning and unpinning never touch logged time or a running session', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $organization->run(function () use ($member, $task): void {
        TimeEntry::factory()->forUser($member->id)->create([
            'project_id' => $task->project_id,
            'task_id'    => $task->id,
        ]);

        TrackingSession::factory()->startedBy($member)->create(['task_id' => $task->id]);
    });

    $entriesBefore  = DB::table('time_entries')->get()->toArray();
    $sessionsBefore = DB::table('tracking_sessions')->get()->toArray();

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();
    $this->withHeaders(tokenHeaderFor($member))->deleteJson(taskPinUrl($organization, $task->id))->assertOk();

    expect(DB::table('time_entries')->get()->toArray())->toEqual($entriesBefore)
        ->and(DB::table('tracking_sessions')->get()->toArray())->toEqual($sessionsBefore);
});

test('a task the caller cannot see is not found', function (string $method, Closure $makeTask): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = $makeTask($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->json($method, taskPinUrl($organization, $task->id));

    $response->assertNotFound();
    expect(storedTaskPins())->toBeEmpty();
})->with([
    'pin'   => ['PUT'],
    'unpin' => ['DELETE'],
])->with([
    'project the caller has not joined' => [fn(Organization $organization) => $organization->run(
        fn() => Task::factory()->create(['project_id' => Project::factory()->create()->id]),
    )],
    'archived project' => [fn(Organization $organization, User $member) => pinnableTaskFor(
        $organization,
        $member,
        projectAttributes: ['archived_at' => now()],
    )],
    'ad-hoc task' => [fn(Organization $organization, User $member) => pinnableTaskFor(
        $organization,
        $member,
        ['is_ad_hoc' => true],
    )],
    'task of another organization' => [function (Organization $organization, User $member) {
        $other = Organization::factory()->create();
        $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

        return pinnableTaskFor($other, $member);
    }],
]);

test('an unknown task id is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, 999_999))->assertNotFound();
    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, 'abc'))->assertNotFound();

    expect(storedTaskPins())->toBeEmpty();
});

test('an unknown organization slug is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl('not-a-real-slug', $task->id))->assertNotFound();

    expect(storedTaskPins())->toBeEmpty();
});

test('a deactivated member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertForbidden();

    expect(storedTaskPins())->toBeEmpty();
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $this->putJson(taskPinUrl($organization, $task->id))->assertUnauthorized();

    expect(storedTaskPins())->toBeEmpty();
});

test('a member cannot remove a colleague pin', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $organization->run(fn() => DB::table('project_user')->insert([
        'organization_id' => $organization->id,
        'project_id'      => $task->project_id,
        'user_id'         => $colleague->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]));

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();
    $this->withHeaders(tokenHeaderFor($colleague))->deleteJson(taskPinUrl($organization, $task->id))->assertOk();

    expect(array_column(storedTaskPins(), 'user_id'))->toBe([$member->id]);
});

test('the pin belongs to the local day of the organization, whatever the member timezone', function (string $timezone, string $expectedDay): void {
    $this->travelTo(Carbon::parse('2026-10-13 02:30:00', 'UTC'));

    $organization = Organization::factory()->create();
    $organization->forceFill(['timezone' => $timezone])->save();
    $member = activeMemberOf($organization);
    $member->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();
    $task = pinnableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();

    expect(array_column(storedTaskPins(), 'pinned_on'))->toBe([$expectedDay]);
})->with([
    'sao paulo, still the previous evening' => ['America/Sao_Paulo', '2026-10-12'],
    'utc'                                   => ['UTC', '2026-10-13'],
    'invalid timezone falls back to utc'    => ['Mars/Olympus_Mons', '2026-10-13'],
]);

test('pinning again on a new day starts a fresh pin and keeps the old one', function (): void {
    $this->travelTo(Carbon::parse('2026-10-12 15:00:00', 'UTC'));

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();

    $this->travelTo(Carbon::parse('2026-10-13 15:00:00', 'UTC'));
    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $task->id))->assertOk();

    expect(array_column(storedTaskPins(), 'pinned_on'))->toBe(['2026-10-12', '2026-10-13']);
});

test('pins go away with their task and with their member', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $task         = pinnableTaskFor($organization, $member);
    $otherTask    = pinnableTaskFor($organization, $colleague);

    $organization->run(function () use ($member, $colleague, $task, $otherTask): void {
        TaskPin::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]);
        TaskPin::factory()->create(['user_id' => $colleague->id, 'task_id' => $otherTask->id]);
    });

    $organization->run(fn() => $task->delete());
    expect(array_column(storedTaskPins(), 'user_id'))->toBe([$colleague->id]);

    $colleague->delete();
    expect(storedTaskPins())->toBeEmpty();
});

test('a retired jira task cannot be pinned while a live one can', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $retired      = pinnableTaskFor($organization, $member, ['is_from_jira' => true, 'jira_task_id' => null, 'jira_issue_id' => '10001', 'jira_issue_key' => 'MOB-1']);
    $live         = pinnableTaskFor($organization, $member);

    $organization->run(fn() => Task::query()->whereKey($live->id)->update([
        'is_from_jira' => true,
        'jira_task_id' => JiraTask::factory()->create()->id,
    ]));

    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $retired->id))->assertNotFound();
    $this->withHeaders(tokenHeaderFor($member))->putJson(taskPinUrl($organization, $live->id))->assertOk();

    expect(storedTaskPins())->toHaveCount(1);
});
