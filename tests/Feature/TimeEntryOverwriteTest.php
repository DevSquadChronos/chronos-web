<?php

declare(strict_types = 1);

use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;

use function Pest\Laravel\actingAs;

/**
 * @return array<int, array{0: string, 1: ?string}>
 */
function dayIntervals(): array
{
    return TimeEntry::query()
        ->orderBy('started_at')
        ->get()
        ->map(fn(TimeEntry $entry): array => [
            $entry->started_at->toIso8601ZuluString(),
            $entry->ended_at?->toIso8601ZuluString(),
        ])
        ->all();
}

test('an overlapping entry is still blocked when the member did not confirm the overwrite', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:30:00Z', '2026-09-15T14:00:00Z');

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasErrors('started_at');
});

test('a confirmed overwrite removes, trims and splits the entries the new one covers', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T12:00:00Z', '2026-09-15T13:15:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:30:00Z', '2026-09-15T14:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T14:15:00Z', '2026-09-15T15:00:00Z');

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['overwrite' => true]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(dayIntervals())->toBe([
        ['2026-09-15T12:00:00Z', '2026-09-15T13:00:00Z'],
        ['2026-09-15T13:00:00Z', '2026-09-15T14:30:00Z'],
        ['2026-09-15T14:30:00Z', '2026-09-15T15:00:00Z'],
    ]));
});

test('a confirmed overwrite splits an entry that spans the new one and moves the later screenshots', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $task         = $organization->run(fn() => editTimeTaskFor($project, 'Discovery'));
    $spanning     = editTimeEntryFor($organization, $member, $project, '2026-09-15T12:00:00Z', '2026-09-15T16:00:00Z', $task);

    $late = $organization->run(fn() => Screenshot::factory()->create([
        'time_entry_id' => $spanning->id,
        'captured_at'   => '2026-09-15T15:00:00Z',
    ]));

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['overwrite' => true]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($late, $spanning, $task): void {
        expect(dayIntervals())->toBe([
            ['2026-09-15T12:00:00Z', '2026-09-15T13:00:00Z'],
            ['2026-09-15T13:00:00Z', '2026-09-15T14:30:00Z'],
            ['2026-09-15T14:30:00Z', '2026-09-15T16:00:00Z'],
        ]);

        $tail = TimeEntry::query()->where('started_at', '2026-09-15 14:30:00')->sole();

        expect($tail->task_id)->toBe($task->id)
            ->and($tail->id)->not->toBe($spanning->id)
            ->and($late->fresh()->time_entry_id)->toBe($tail->id);
    });
});

test('a confirmed overwrite while editing leaves the edited entry itself alone', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T09:30:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:30:00Z', '2026-09-15T10:30:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, ['overwrite' => true]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(dayIntervals())->toBe([
        ['2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z'],
        ['2026-09-15T10:00:00Z', '2026-09-15T10:30:00Z'],
    ]));
});

test('a running entry is never overwritten', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:30:00Z', null);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['overwrite' => true]))
        ->assertSessionHasErrors('started_at');

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(1));
});
