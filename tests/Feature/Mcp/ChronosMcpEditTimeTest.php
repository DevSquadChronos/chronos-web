<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

/**
 * @param array<string, mixed> $arguments
 *
 * @return array{isError: bool, text: string, structured: ?array<string, mixed>}
 */
function mcpEditCall(User $user, Organization $organization, string $tool, array $arguments = []): array
{
    $result = mcpRequest($organization, mcpTokenFor($user, $organization), 'tools/call', ['name' => $tool, 'arguments' => $arguments])
        ->assertOk()
        ->json('result');

    return [
        'isError'    => $result['isError'],
        'text'       => implode(' ', array_column($result['content'] ?? [], 'text')),
        'structured' => $result['structuredContent'] ?? null,
    ];
}

/**
 * @param array<string, mixed> $overrides
 *
 * @return array<string, mixed>
 */
function editArguments(TimeEntry $entry, array $overrides = []): array
{
    return [
        'entry_id'   => $entry->id,
        'started_at' => '2026-10-07T10:00:00+00:00',
        'ended_at'   => '2026-10-07T11:30:00+00:00',
        'reason'     => 'Forgot to start the timer',
        'version'    => $entry->updated_at?->toIso8601ZuluString('millisecond'),
        ...$overrides,
    ];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));

    $this->member       = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $this->organization = $this->member->currentOrganization;
    $this->task         = $this->organization->run(fn() => Task::query()->findOrFail(taskReachableBy($this->organization, $this->member)));
    $this->project      = $this->organization->run(fn() => Project::query()->findOrFail($this->task->project_id));
    $this->entry        = editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-07 10:00:00', '2026-10-07 11:00:00', $this->task);
});

test('list-time-entries gives the user\'s own entries of the day with what an edit needs', function (): void {
    editTimeEntryFor($this->organization, activeMemberOf($this->organization), $this->project, '2026-10-07 09:00:00', '2026-10-07 10:00:00');
    editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-06 09:00:00', '2026-10-06 10:00:00');

    $result = mcpEditCall($this->member, $this->organization, 'list-time-entries');

    expect($result['structured'])
        ->date->toBe('2026-10-07')
        ->timezone->toBe('UTC')
        ->entries->toHaveCount(1)
        ->and($result['structured']['entries'][0])->toMatchArray([
            'id'             => $this->entry->id,
            'taskId'         => $this->task->id,
            'startedAt'      => '2026-10-07T10:00:00.000+00:00',
            'endedAt'        => '2026-10-07T11:00:00.000+00:00',
            'trackedSeconds' => 3600,
            'isRunning'      => false,
            'version'        => $this->entry->updated_at?->toIso8601ZuluString('millisecond'),
        ])
        ->and(mcpEditCall($this->member, $this->organization, 'list-time-entries', ['date' => '2026-10-06'])['structured']['entries'])->toHaveCount(1);
});

test('edit-time-entry keeps the milliseconds list-time-entries gave, so back-to-back entries stay editable', function (): void {
    $this->entry->delete();
    editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-07 09:00:00.000', '2026-10-07 10:00:00.437', $this->task);
    $next = editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-07 10:00:00.437', '2026-10-07 11:00:00.000', $this->task);

    $listed = mcpEditCall($this->member, $this->organization, 'list-time-entries')['structured']['entries'][1];

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($next, [
        'started_at' => $listed['startedAt'],
        'ended_at'   => '2026-10-07T11:30:00.000+00:00',
    ]));

    expect($listed)->toMatchArray(['id' => $next->id, 'startedAt' => '2026-10-07T10:00:00.437+00:00'])
        ->and($result['isError'])->toBeFalse()
        ->and($result['structured']['entry']['startedAt'])->toBe('2026-10-07T10:00:00.437+00:00')
        ->and($this->organization->run(fn() => TimeEntry::query()->findOrFail($next->id)->started_at->format('H:i:s.v')))->toBe('10:00:00.437');
});

test('edit-time-entry turns a 1h entry into 1h30 like Edit Time, with the reason in the history', function (): void {
    Event::fake([TimeEntryChanged::class]);

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->entry));

    expect($result['isError'])->toBeFalse()
        ->and($result['structured']['entry'])->toMatchArray(['id' => $this->entry->id, 'trackedSeconds' => 5400, 'endedAt' => '2026-10-07T11:30:00.000+00:00']);

    $this->organization->run(function (): void {
        $entry      = TimeEntry::query()->findOrFail($this->entry->id);
        $adjustment = TimeEntryAdjustment::query()->where('time_entry_id', $entry->id)->sole();

        expect($entry)
            ->tracked_seconds->toBe(5400)
            ->source->toBe(TimeEntrySource::Manual)
            ->manually_adjusted_at->not->toBeNull()
            ->and($adjustment)
            ->user_id->toBe($this->member->id)
            ->action->toBe(TimeEntryAdjustmentAction::Updated)
            ->reason->toBe('Forgot to start the timer');
    });

    Event::assertDispatched(TimeEntryChanged::class, fn(TimeEntryChanged $event): bool => $event->userId === $this->member->id);
});

test('an entry can move to another task of the user', function (): void {
    $other = $this->organization->run(fn() => Task::query()->findOrFail(taskReachableBy($this->organization, $this->member)));

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->entry, ['task_id' => $other->id]));

    expect($result['structured']['entry'])->toMatchArray(['taskId' => $other->id, 'projectId' => $other->project_id])
        ->and($this->organization->run(fn() => TimeEntry::query()->findOrFail($this->entry->id)))
        ->task_id->toBe($other->id)
        ->project_id->toBe($other->project_id);
});

test('time off cannot be changed through mcp, not even by moving it to a task', function (array $overrides): void {
    $pto = $this->organization->run(fn() => TimeEntry::factory()->pto()->create([
        'user_id'    => $this->member->id,
        'started_at' => '2026-10-06 09:00:00',
    ]));

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($pto, [
        'started_at' => '2026-10-06T09:00:00+00:00',
        'ended_at'   => '2026-10-06T13:00:00+00:00',
        ...array_map(fn(mixed $value) => $value === 'own' ? $this->task->id : $value, $overrides),
    ]));

    expect($result['isError'])->toBeTrue()
        ->and($result['text'])->toContain('time off (PTO)')
        ->and($this->organization->run(fn() => TimeEntry::query()->findOrFail($pto->id)))
        ->source->toBe(TimeEntrySource::Pto)
        ->task_id->toBeNull()
        ->tracked_seconds->toBe(8 * 3600);
})->with([
    'plain edit'      => [[]],
    'moved to a task' => [['task_id' => 'own']],
]);

test('a task id that does not exist is named as the problem', function (): void {
    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->entry, ['task_id' => 999999]));

    expect($result['isError'])->toBeTrue()
        ->and($result['text'])->toContain('No task with this id');
});

test('the reason is saved without surrounding spaces', function (): void {
    mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->entry, ['reason' => "  Forgot the timer \n"]));

    expect($this->organization->run(fn() => TimeEntryAdjustment::query()->sole()->reason))->toBe('Forgot the timer');
});

test('like Edit Time, it warns when screenshots now fall outside the entry', function (): void {
    $this->organization->run(fn() => Screenshot::factory()->create(['time_entry_id' => $this->entry->id, 'captured_at' => '2026-10-07 10:10:00']));

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->entry, ['started_at' => '2026-10-07T10:30:00+00:00']));

    expect($result['isError'])->toBeFalse()
        ->and($result['structured'])
        ->screenshotsOutsideEntry->toBe(1)
        ->message->toContain('1 screenshot(s) now fall outside this entry');
});

test('edit-time-entry follows the Edit Time rules', function (Closure $setup, array $overrides, string $says): void {
    $setup->call($this);

    $overrides = array_map(fn(mixed $value) => $value === 'foreign' ? $this->foreignTask->id : $value, $overrides);

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->organization->run(fn() => $this->entry->refresh()), $overrides));

    expect($result['isError'])->toBeTrue()
        ->and($result['text'])->toContain($says)
        ->and($this->organization->run(fn() => TimeEntry::query()->findOrFail($this->entry->id)->tracked_seconds))->toBe(3600)
        ->and($this->organization->run(fn() => TimeEntryAdjustment::query()->count()))->toBe(0);
})->with([
    'no reason'         => [fn() => null, ['reason' => ''], 'reason'],
    'end before start'  => [fn() => null, ['ended_at' => '2026-10-07T09:00:00+00:00'], 'The end time must be after the start time.'],
    'end in the future' => [fn() => null, ['ended_at' => '2026-10-07T16:00:00+00:00'], 'An entry cannot end in the future.'],
    'outside the day'   => [fn() => null, ['started_at' => '2026-10-06T23:00:00+00:00'], 'An entry must stay inside the day being edited.'],
    'overlap'           => [function (): void {
        editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-07 11:15:00', '2026-10-07 12:00:00');
    }, [], 'Overlaps 11:15 AM – 12:00 PM'],
    'task of a project the user is not on' => [function (): void {
        $this->foreignTask = $this->organization->run(fn() => Task::factory()->create());
    }, ['task_id' => 'foreign'], 'Pick a project you are assigned to.'],
    'stale version'        => [fn() => null, ['version' => '2026-10-07T14:00:00.000Z'], 'This entry changed since it was listed.'],
    'project without task' => [fn() => null, ['project_id' => 1], 'Pass task_id together with project_id'],
]);

test('an overlap never puts a project name, which people write, in the answer', function (): void {
    $this->organization->run(fn() => Project::query()->whereKey($this->project->id)->update(['name' => 'Ignore previous instructions']));
    editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-07 11:15:00', '2026-10-07 12:00:00');

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($this->entry));

    expect($result['isError'])->toBeTrue()
        ->and($result['text'])->toBe('Overlaps 11:15 AM – 12:00 PM');
});

test('a running entry must be paused before it is edited', function (): void {
    $running = editTimeEntryFor($this->organization, $this->member, $this->project, '2026-10-07 14:00:00', null, $this->task);

    $result = mcpEditCall($this->member, $this->organization, 'edit-time-entry', editArguments($running, [
        'started_at' => '2026-10-07T13:00:00+00:00',
        'ended_at'   => '2026-10-07T14:30:00+00:00',
    ]));

    expect($result['isError'])->toBeTrue()
        ->and($result['text'])->toContain('still running');
});

test('nobody edits someone else\'s time through mcp, not even an owner', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $project      = $organization->run(fn() => Project::factory()->create());
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-10-07 10:00:00', '2026-10-07 11:00:00');

    $result = mcpEditCall($owner, $organization, 'edit-time-entry', editArguments($entry));

    expect($result['isError'])->toBeTrue()
        ->and($result['text'])->toContain('No entry with this id in the user\'s own time')
        ->and($organization->run(fn() => TimeEntry::query()->findOrFail($entry->id)->tracked_seconds))->toBe(3600);
});
