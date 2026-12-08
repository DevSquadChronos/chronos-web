<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->member       = activeMemberOf($this->organization);
    $this->key          = OrganizationApiKey::generateKey();

    $this->organization->run(fn() => OrganizationApiKey::factory()->withKey($this->key)->create());
});

/** @param array<string, mixed> $query */
function worklog(array $query): TestResponse
{
    return test()->withHeaders(['Authorization' => 'Bearer ' . test()->key])
        ->getJson(route('api.external.activity.worklog', $query));
}

/** @param array<string, mixed> $attributes */
function worklogEntry(User $member, string $startedAt, ?int $seconds, array $attributes = []): TimeEntry
{
    return test()->organization->run(function () use ($member, $startedAt, $seconds, $attributes): TimeEntry {
        $started = CarbonImmutable::parse($startedAt);

        return TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => $started,
            'ended_at'         => $seconds === null ? null : $started->addSeconds($seconds),
            'captured_seconds' => $seconds ?? 0,
            'tracked_seconds'  => $seconds ?? 0,
            ...$attributes,
        ]);
    });
}

/** @return array<string, string> */
function worklogDay(string $date = '2026-11-03'): array
{
    return ['from' => "{$date}T00:00:00.000Z", 'to' => CarbonImmutable::parse($date)->addDay()->format('Y-m-d') . 'T00:00:00.000Z'];
}

test('the day sums the finished entries and leaves the running one out', function (): void {
    worklogEntry($this->member, '2026-11-03T11:00:00Z', 6 * 3600);
    worklogEntry($this->member, '2026-11-03T18:00:00Z', 3600, ['manually_adjusted_at' => now(), 'source' => 'manual']);
    $running = worklogEntry($this->member, '2026-11-03T20:00:00Z', null);

    $response = worklog([...worklogDay(), 'user_id' => $this->member->id])->assertOk();

    expect(array_sum($response->json('data.*.seconds')))->toBe(7 * 3600)
        ->and($response->json('data.*.id'))->not->toContain($running->id)
        ->and($response->json('data.*.source'))->toBe(['tracked', 'manual']);
});

test('instants stay in UTC for a non-UTC organization', function (): void {
    $this->organization->update(['timezone' => 'Asia/Tokyo']);
    worklogEntry($this->member, '2026-11-03T11:00:00Z', 3600);

    worklog([...worklogDay(), 'user_id' => $this->member->id])
        ->assertOk()
        ->assertJsonPath('data.0.start', '2026-11-03T11:00:00.000Z');
});

test('an entry carries its project, task and the reason of its latest adjustment', function (): void {
    [$entry, $project, $task] = $this->organization->run(function () {
        $project = Project::factory()->create(['name' => 'Chronos']);
        $task    = Task::factory()->create(['project_id' => $project->id, 'title' => 'DTT-222 External API']);

        return [worklogEntry($this->member, '2026-11-03T11:00:00Z', 6 * 3600, ['project_id' => $project->id, 'task_id' => $task->id]), $project, $task];
    });

    $this->organization->run(function () use ($entry): void {
        TimeEntryAdjustment::factory()->create(['time_entry_id' => $entry->id, 'action' => TimeEntryAdjustmentAction::Created, 'reason' => 'First']);
        TimeEntryAdjustment::factory()->create(['time_entry_id' => $entry->id, 'action' => TimeEntryAdjustmentAction::Updated, 'reason' => 'Lunch break']);
    });

    worklog(worklogDay())
        ->assertOk()
        ->assertExactJson([
            'data' => [[
                'id'      => $entry->id,
                'user_id' => $this->member->id,
                'start'   => '2026-11-03T11:00:00.000Z',
                'end'     => '2026-11-03T17:00:00.000Z',
                'seconds' => 21600,
                'source'  => 'tracked',
                'project' => ['id' => $project->id, 'name' => 'Chronos'],
                'task'    => ['id' => $task->id, 'name' => 'DTT-222 External API'],
                'reason'  => 'Lunch break',
            ]],
            'links' => ['first' => null, 'last' => null, 'prev' => null, 'next' => null],
            'meta'  => [
                'path'        => route('api.external.activity.worklog'),
                'per_page'    => 500,
                'next_cursor' => null,
                'prev_cursor' => null,
            ],
        ]);
});

test('a pto comes back with its source, its reason and no project', function (): void {
    $pto = $this->organization->run(fn() => TimeEntry::factory()->pto()->forUser($this->member->id)->create([
        'started_at' => '2026-11-04 06:00:00',
        'ended_at'   => '2026-11-04 14:00:00',
    ]));

    $this->organization->run(fn() => TimeEntryAdjustment::factory()->create(['time_entry_id' => $pto->id, 'reason' => 'PTO - Christmas']));

    worklog(worklogDay('2026-11-04'))
        ->assertOk()
        ->assertJsonPath('data.0.source', 'pto')
        ->assertJsonPath('data.0.project', null)
        ->assertJsonPath('data.0.task', null)
        ->assertJsonPath('data.0.reason', 'PTO - Christmas')
        ->assertJsonPath('data.0.seconds', 8 * 3600);
});

test('without a member every member is returned, deactivated included', function (): void {
    $deactivated = activeMemberOf($this->organization);
    $this->organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);

    worklogEntry($this->member, '2026-11-03T11:00:00Z', 3600);
    worklogEntry($deactivated, '2026-11-03T12:00:00Z', 3600);

    expect(worklog(worklogDay())->assertOk()->json('data.*.user_id'))
        ->toBe([$this->member->id, $deactivated->id]);
});

test('a member filter returns only that member', function (): void {
    $other = activeMemberOf($this->organization);

    worklogEntry($this->member, '2026-11-03T11:00:00Z', 3600);
    worklogEntry($other, '2026-11-03T12:00:00Z', 3600);

    expect(worklog([...worklogDay(), 'user_id' => $other->id])->json('data.*.user_id'))->toBe([$other->id]);
});

test('discarded time is left out of the seconds', function (): void {
    worklogEntry($this->member, '2026-11-03T11:00:00Z', 3600, ['tracked_seconds' => 3000]);

    worklog(worklogDay())->assertJsonPath('data.0.seconds', 3000);
});

test('the window includes its start and excludes its end', function (): void {
    $atStart = worklogEntry($this->member, '2026-11-03T00:00:00Z', 600);
    worklogEntry($this->member, '2026-11-04T00:00:00Z', 600);
    worklogEntry($this->member, '2026-11-02T23:50:00Z', 1200);

    expect(worklog(worklogDay())->json('data.*.id'))->toBe([$atStart->id]);
});

test('other organizations entries are left out', function (): void {
    $other    = Organization::factory()->create();
    $outsider = activeMemberOf($other);
    $other->run(fn() => TimeEntry::factory()->forUser($outsider->id)->create(['started_at' => '2026-11-03 10:00:00', 'ended_at' => '2026-11-03 11:00:00']));

    worklog(worklogDay())->assertOk()->assertJsonCount(0, 'data');
});

test('entries are ordered by start then id', function (): void {
    $second = worklogEntry($this->member, '2026-11-03T12:00:00Z', 600);
    $first  = worklogEntry($this->member, '2026-11-03T10:00:00Z', 600);
    $tie    = worklogEntry(activeMemberOf($this->organization), '2026-11-03T12:00:00Z', 600);

    expect(worklog(worklogDay())->json('data.*.id'))->toBe([$first->id, $second->id, $tie->id]);
});

test('pages follow the cursor without repeating entries', function (): void {
    $ids = collect(range(0, 4))
        ->map(fn(int $hour) => worklogEntry($this->member, sprintf('2026-11-03T%02d:00:00Z', 10 + $hour), 600)->id)
        ->all();

    $first  = worklog([...worklogDay(), 'per_page' => 2])->assertOk();
    $cursor = $first->json('meta.next_cursor');

    $second = worklog([...worklogDay(), 'per_page' => 2, 'cursor' => $cursor])->assertOk();
    $third  = worklog([...worklogDay(), 'per_page' => 2, 'cursor' => $second->json('meta.next_cursor')])->assertOk();

    expect([...$first->json('data.*.id'), ...$second->json('data.*.id'), ...$third->json('data.*.id')])->toBe($ids)
        ->and($third->json('meta.next_cursor'))->toBeNull();
});

test('an invalid query is refused', function (array $query, string $field): void {
    $outsider = activeMemberOf(Organization::factory()->create());

    $query = array_map(fn($value) => $value === 'outsider' ? $outsider->id : $value, $query);

    worklog($query)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing from'         => [['to' => '2026-11-04T00:00:00Z'], 'from'],
    'not an instant'       => [['from' => '2026-11-03', 'to' => '2026-11-04T00:00:00Z'], 'from'],
    'to not after from'    => [['from' => '2026-11-03T00:00:00Z', 'to' => '2026-11-03T00:00:00Z'], 'to'],
    'more than 31 days'    => [['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-01T00:00:01Z'], 'to'],
    'another organization' => [['from' => '2026-11-03T00:00:00Z', 'to' => '2026-11-04T00:00:00Z', 'user_id' => 'outsider'], 'user_id'],
    'too many per page'    => [['from' => '2026-11-03T00:00:00Z', 'to' => '2026-11-04T00:00:00Z', 'per_page' => 1001], 'per_page'],
]);

test('exactly 31 days is accepted', function (): void {
    worklog(['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-01T00:00:00Z'])->assertOk();
});
