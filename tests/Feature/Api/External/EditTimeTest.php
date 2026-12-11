<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-10T12:00:00Z'));

    $this->organization = Organization::factory()->create();
    $this->admin        = activeMemberOf($this->organization);
    $this->member       = activeMemberOf($this->organization);
    $this->key          = OrganizationApiKey::generateKey();

    $this->organization->run(fn() => OrganizationApiKey::factory()->withKey($this->key)->create(['connected_by_user_id' => $this->admin->id]));

    [$this->project, $this->task] = $this->organization->run(function (): array {
        $project = Project::factory()->create();
        $task    = Task::factory()->create(['project_id' => $project->id]);

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $this->member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return [$project, $task];
    });
});

/** @param array<string, mixed> $overrides */
function addTime(array $overrides = []): TestResponse
{
    return test()->withHeaders(['Authorization' => 'Bearer ' . test()->key])
        ->postJson(route('api.external.activity.edit-time'), [
            'user_id'    => test()->member->id,
            'start'      => '2026-11-04T09:00:00.000Z',
            'end'        => '2026-11-04T11:00:00.000Z',
            'project_id' => test()->project->id,
            'task_id'    => test()->task->id,
            'reason'     => 'Forgot to track the call',
            ...$overrides,
        ]);
}

function trackedEntry(User $member, string $startedAt, ?string $endedAt, bool $pto = false): TimeEntry
{
    return test()->organization->run(function () use ($member, $startedAt, $endedAt, $pto): TimeEntry {
        $started = CarbonImmutable::parse($startedAt);
        $ended   = $endedAt === null ? null : CarbonImmutable::parse($endedAt);
        $seconds = $ended instanceof CarbonImmutable ? (int) $started->diffInSeconds($ended) : 0;

        return TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => $started,
            'ended_at'         => $ended,
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
            ...($pto ? ['source' => TimeEntrySource::Pto, 'project_id' => null, 'task_id' => null] : []),
        ]);
    });
}

/** @return array<int, array{0: string, 1: ?string, 2: string}> */
function entryIntervals(User $member): array
{
    return test()->organization->run(fn() => TimeEntry::query()
        ->where('user_id', $member->id)
        ->orderBy('started_at')
        ->get()
        ->map(fn(TimeEntry $entry): array => [
            $entry->started_at->toIso8601ZuluString(),
            $entry->ended_at?->toIso8601ZuluString(),
            $entry->source->value,
        ])
        ->all());
}

test('a manual entry is created on the project and task and returned', function (): void {
    $response = addTime()->assertCreated();

    $entry = $this->organization->run(fn() => TimeEntry::query()->sole());

    $response->assertExactJson(['data' => [
        'id'      => $entry->id,
        'user_id' => $this->member->id,
        'start'   => '2026-11-04T09:00:00.000Z',
        'end'     => '2026-11-04T11:00:00.000Z',
        'seconds' => 2 * 3600,
        'source'  => 'manual',
        'project' => ['id' => $this->project->id, 'name' => $this->project->name],
        'task'    => ['id' => $this->task->id, 'name' => $this->task->title],
        'reason'  => 'Forgot to track the call',
    ]]);

    expect($entry->source)->toBe(TimeEntrySource::Manual)
        ->and($entry->manually_adjusted_at)->not->toBeNull();
});

test('the task is optional', function (): void {
    addTime(['task_id' => null])->assertCreated()->assertJsonPath('data.task', null);
});

test('the entry overwrites the finished time it overlaps and leaves the rest alone', function (): void {
    trackedEntry($this->member, '2026-11-04T08:00:00Z', '2026-11-04T10:00:00Z');
    trackedEntry($this->member, '2026-11-04T10:30:00Z', '2026-11-04T10:45:00Z');
    trackedEntry($this->member, '2026-11-04T10:50:00Z', '2026-11-04T12:00:00Z');
    trackedEntry($this->member, '2026-11-04T13:00:00Z', '2026-11-04T14:00:00Z');

    addTime()->assertCreated();

    expect(entryIntervals($this->member))->toBe([
        ['2026-11-04T08:00:00Z', '2026-11-04T09:00:00Z', 'manual'],
        ['2026-11-04T09:00:00Z', '2026-11-04T11:00:00Z', 'manual'],
        ['2026-11-04T11:00:00Z', '2026-11-04T12:00:00Z', 'manual'],
        ['2026-11-04T13:00:00Z', '2026-11-04T14:00:00Z', 'tracked'],
    ]);
});

test('the entry splits an entry that spans it', function (): void {
    trackedEntry($this->member, '2026-11-04T08:00:00Z', '2026-11-04T12:00:00Z');

    addTime()->assertCreated();

    expect(entryIntervals($this->member))->toBe([
        ['2026-11-04T08:00:00Z', '2026-11-04T09:00:00Z', 'manual'],
        ['2026-11-04T09:00:00Z', '2026-11-04T11:00:00Z', 'manual'],
        ['2026-11-04T11:00:00Z', '2026-11-04T12:00:00Z', 'tracked'],
    ]);
});

test('an entry overlapping a running timer is refused and stores nothing', function (): void {
    $running = trackedEntry($this->member, '2026-11-04T10:00:00Z', null);

    addTime()
        ->assertConflict()
        ->assertExactJson([
            'message' => "{$this->member->name} has a timer running since 2026-11-04T10:00:00Z that overlaps the time.",
            'code'    => 'running_entry_overlaps',
        ]);

    $this->organization->run(fn() => expect(TimeEntry::query()->count())->toBe(1)
        ->and($running->fresh()->ended_at)->toBeNull());
});

test('an entry overlapping a PTO is refused and leaves everything as it was', function (): void {
    trackedEntry($this->member, '2026-11-04T10:00:00Z', '2026-11-04T18:00:00Z', pto: true);
    trackedEntry($this->member, '2026-11-04T08:00:00Z', '2026-11-04T09:30:00Z');

    addTime()
        ->assertConflict()
        ->assertJsonPath('code', 'overlaps_pto');

    expect(entryIntervals($this->member))->toBe([
        ['2026-11-04T08:00:00Z', '2026-11-04T09:30:00Z', 'tracked'],
        ['2026-11-04T10:00:00Z', '2026-11-04T18:00:00Z', 'pto'],
    ]);
});

test('an entry next to a PTO is accepted', function (): void {
    trackedEntry($this->member, '2026-11-04T11:00:00Z', '2026-11-04T19:00:00Z', pto: true);

    addTime()->assertCreated();
});

test('the adjustment records the connecting admin and the reason', function (): void {
    addTime()->assertCreated();

    $adjustment = $this->organization->run(fn() => TimeEntryAdjustment::query()->sole());

    expect($adjustment->user_id)->toBe($this->admin->id)
        ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created)
        ->and($adjustment->reason)->toBe('Forgot to track the call');
});

test('the member is told the entries changed', function (): void {
    Event::fake([TimeEntryChanged::class]);

    addTime()->assertCreated();

    Event::assertDispatched(TimeEntryChanged::class, fn(TimeEntryChanged $event) => $event->userId === $this->member->id
        && $event->organizationSlug === $this->organization->slug
        && $event->action === TimeEntryAdjustmentAction::Created);
});

test('an invalid entry is refused', function (array $overrides, string $field): void {
    $outsider = activeMemberOf(Organization::factory()->create());

    $overrides = array_map(fn($value) => $value === 'outsider' ? $outsider->id : $value, $overrides);

    addTime($overrides)->assertUnprocessable()->assertJsonValidationErrors($field);

    $this->organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
})->with([
    'end not after start'  => [['end' => '2026-11-04T09:00:00.000Z'], 'end'],
    'ends in the future'   => [['start' => '2026-11-10T11:00:00.000Z', 'end' => '2026-11-10T13:00:00.000Z'], 'end'],
    'longer than 24 hours' => [['end' => '2026-11-05T09:00:01.000Z'], 'end'],
    'missing reason'       => [['reason' => null], 'reason'],
    'reason too long'      => [['reason' => str_repeat('a', 501)], 'reason'],
    'not an instant'       => [['start' => '2026-11-04'], 'start'],
    'missing project'      => [['project_id' => null], 'project_id'],
    'another organization' => [['user_id' => 'outsider'], 'user_id'],
    'missing member'       => [['user_id' => null], 'user_id'],
]);

test('a project the member is not assigned to is refused', function (): void {
    $other = $this->organization->run(fn() => Project::factory()->create());

    addTime(['project_id' => $other->id, 'task_id' => null])->assertUnprocessable()->assertJsonValidationErrors('project_id');
});

test('an archived project is refused', function (): void {
    $this->organization->run(fn() => $this->project->forceFill(['archived_at' => now()])->save());

    addTime()->assertUnprocessable()->assertJsonValidationErrors('project_id');
});

test('a task of another project is refused', function (): void {
    $foreign = $this->organization->run(fn() => Task::factory()->create());

    addTime(['task_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('task_id');
});

test('a one-off task is refused', function (): void {
    $adHoc = $this->organization->run(fn() => Task::factory()->adHoc()->create(['project_id' => $this->project->id]));

    addTime(['task_id' => $adHoc->id])->assertUnprocessable()->assertJsonValidationErrors('task_id');
});
