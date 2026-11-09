<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;

use function Pest\Laravel\actingAs;

function timeEntryDestroyUrl(Organization $organization, TimeEntry | int $entry): string
{
    return route('time.entries.destroy', [
        'organization' => $organization->slug,
        'timeEntry'    => $entry instanceof TimeEntry ? $entry->id : $entry,
    ]);
}

/** @return array<string, mixed> */
function timeEntryDestroyPayload(TimeEntry $entry, array $overrides = []): array
{
    return [
        'reason'  => 'Duplicate of the 10:42 entry',
        'version' => $entry->updated_at->toIso8601ZuluString('millisecond'),
        ...$overrides,
    ];
}

test('a member removes one of their own entries', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $entry), timeEntryDestroyPayload($entry))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->find($entry->id))->toBeNull()
            ->and(TimeEntry::query()->withTrashed()->findOrFail($entry->id)->deleted_at)->not->toBeNull();
    });
});

test('removing an entry keeps its screenshots', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($entry): void {
        Screenshot::factory()->count(3)->create(['time_entry_id' => $entry->id]);
    });

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $entry), timeEntryDestroyPayload($entry))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry): void {
        expect(Screenshot::query()->where('time_entry_id', $entry->id)->count())->toBe(3);
    });
});

test('the removal records the actor, the action and the reason', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $entry), timeEntryDestroyPayload($entry))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry, $member): void {
        $adjustment = TimeEntryAdjustment::query()->where('time_entry_id', $entry->id)->sole();

        expect($adjustment->action)->toBe(TimeEntryAdjustmentAction::Deleted)
            ->and($adjustment->user_id)->toBe($member->id)
            ->and($adjustment->reason)->toBe('Duplicate of the 10:42 entry');
    });
});

test('a reason is required to remove an entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $entry), timeEntryDestroyPayload($entry, ['reason' => '']))
        ->assertSessionHasErrors('reason');

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->find($entry->id))->not->toBeNull();
    });
});

test('a running entry cannot be removed', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', null);

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $entry), timeEntryDestroyPayload($entry))
        ->assertSessionHasErrors('reason');

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->find($entry->id))->not->toBeNull();
    });
});

test('a stale version is refused and says so', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $entry), timeEntryDestroyPayload($entry, [
            'version' => '2020-01-01T00:00:00.000Z',
        ]))
        ->assertSessionHasErrors('version');

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->find($entry->id))->not->toBeNull();
    });
});

test('another member entry is answered with a not found response', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $theirs = editTimeEntryFor($organization, $colleague, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->delete(timeEntryDestroyUrl($organization, $theirs), timeEntryDestroyPayload($theirs))
        ->assertNotFound();

    $organization->run(function () use ($theirs): void {
        expect(TimeEntry::query()->find($theirs->id))->not->toBeNull();
    });
});

test('a destroy with no member behaves exactly as it does today', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->delete(timeEntryUpdateUrl($organization, $entry), [
            'reason'  => 'Tracked by mistake',
            'version' => $entry->updated_at->toIso8601ZuluString('millisecond'),
        ])
        ->assertRedirect();

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->find($entry->id))->toBeNull();
    });
});
