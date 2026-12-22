<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

function timeEntryUpdateEntryWithDeletedCapture(Organization $organization, User $member, Project $project, int $displays = 1): TimeEntry
{
    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z', $organization->run(fn() => editTimeTaskFor($project)));

    return $organization->run(function () use ($entry, $member, $displays): TimeEntry {
        $screenshots = array_map(
            fn(int $displayIndex): Screenshot => Screenshot::factory()->lasting(600)->create([
                'time_entry_id' => $entry->id,
                'captured_at'   => '2026-09-15T10:30:00Z',
                'display_index' => $displayIndex,
            ]),
            range(0, $displays - 1),
        );

        app(DeleteScreencasts::class)->handle($member, $member, [$screenshots[0]->id]);

        return $entry->fresh();
    });
}

test('a member corrects the times of their own entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry): void {
        $fresh = TimeEntry::query()->findOrFail($entry->id);

        expect($fresh->ended_at->toIso8601ZuluString('millisecond'))->toBe('2026-09-15T10:00:00.000Z')
            ->and($fresh->tracked_seconds)->toBe(3600)
            ->and($fresh->captured_seconds)->toBe(3600)
            ->and($fresh->manually_adjusted_at)->not->toBeNull();
    });
});

test('a successful update records the actor, the action and the reason', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry, $member): void {
        $adjustment = TimeEntryAdjustment::query()->where('time_entry_id', $entry->id)->sole();

        expect($adjustment->action)->toBe(TimeEntryAdjustmentAction::Updated)
            ->and($adjustment->user_id)->toBe($member->id)
            ->and($adjustment->reason)->toBe('The tracker kept running through lunch')
            ->and($adjustment->changes['before']['ended_at'])->toBe('2026-09-15T11:00:00.000Z')
            ->and($adjustment->changes['after']['ended_at'])->toBe('2026-09-15T10:00:00.000Z');
    });
});

test('a reason is required on every edit', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, ['reason' => '']))
        ->assertSessionHasErrors('reason');

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->findOrFail($entry->id)->manually_adjusted_at)->toBeNull();
    });
});

test('an end time that is not after the start time is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'ended_at' => '2026-09-15T09:00:00.000Z',
        ]))
        ->assertSessionHasErrors('ended_at');
});

test('an overlap with another entry of the same member is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:30:00Z', '2026-09-15T11:30:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'ended_at' => '2026-09-15T11:00:00.000Z',
        ]))
        ->assertSessionHasErrors('started_at');
});

test('a task is required on every edit', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, ['task_id' => null]))
        ->assertSessionHasErrors('task_id');
});

test('an overlapping edit names the entry it collides with', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:30:00Z', '2026-09-15T11:30:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'ended_at' => '2026-09-15T11:00:00.000Z',
        ]))
        ->assertSessionHasErrors(['started_at' => 'Overlaps 10:30 AM – 11:30 AM (Notion: DevSquad)']);
});

test('an entry may keep its own range without tripping the overlap check', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertSessionHasNoErrors();
});

test('an edit that keeps the exact start does not collide with the entry ending seconds before it', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T18:01:44.994Z', '2026-09-15T18:12:15.589Z');
    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T18:12:16.855Z', '2026-09-15T18:33:15.121Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T18:12:16.855Z',
            'ended_at'   => '2026-09-15T18:34:00.000Z',
        ]))
        ->assertSessionHasNoErrors();
});

test('an edit that rounds the start down to the minute overlaps the entry ending seconds before it', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T18:01:44.994Z', '2026-09-15T18:12:15.589Z');
    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T18:12:16.855Z', '2026-09-15T18:33:15.121Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T18:12:00.000Z',
            'ended_at'   => '2026-09-15T18:34:00.000Z',
        ]))
        ->assertSessionHasErrors('started_at');
});

test('a range outside the viewed day is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T23:30:00.000Z',
            'ended_at'   => '2026-09-16T00:30:00.000Z',
        ]))
        ->assertSessionHasErrors('ended_at');
});

test('a range in the future is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $tomorrow = CarbonImmutable::now('UTC')->addDay();
    $entry    = editTimeEntryFor(
        $organization,
        $member,
        $project,
        $tomorrow->setTime(9, 0)->toIso8601ZuluString(),
        $tomorrow->setTime(10, 0)->toIso8601ZuluString(),
    );

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'date'       => $tomorrow->toDateString(),
            'started_at' => $tomorrow->setTime(9, 0)->toIso8601ZuluString('millisecond'),
            'ended_at'   => $tomorrow->setTime(11, 0)->toIso8601ZuluString('millisecond'),
        ]))
        ->assertSessionHasErrors('ended_at');
});

test('a running entry cannot be edited', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', null);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertSessionHasErrors('ended_at');
});

test('a stale version is refused and says so', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'version' => '2020-01-01T00:00:00.000Z',
        ]))
        ->assertSessionHasErrors('version');

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->findOrFail($entry->id)->manually_adjusted_at)->toBeNull();
    });
});

test('another member entry is answered with a not found response', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $theirs = editTimeEntryFor($organization, $colleague, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $theirs), timeEntryUpdatePayload($project, $theirs))
        ->assertNotFound();
});

test('a project the member does not belong to is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $foreign = $organization->run(fn() => Project::factory()->create());

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'project_id' => $foreign->id,
        ]))
        ->assertSessionHasErrors('project_id');
});

test('an update with no member behaves exactly as it does today', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry, $member): void {
        expect(TimeEntry::query()->findOrFail($entry->id)->user_id)->toBe($member->id);
    });
});

test('another member entry is still refused when no member is given', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $colleague = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $project   = editTimeProjectFor($organization, $colleague);
    $entry     = editTimeEntryFor($organization, $colleague, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertNotFound();
});

test('a correction that leaves screenshots outside the new range warns about them', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    $organization->run(function () use ($entry): void {
        foreach (['2026-09-15T09:30:00Z', '2026-09-15T10:30:00Z', '2026-09-15T10:45:00Z'] as $capturedAt) {
            Screenshot::factory()->create([
                'time_entry_id' => $entry->id,
                'captured_at'   => CarbonImmutable::parse($capturedAt),
            ]);
        }
    });

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'warning')
        ->assertInertiaFlash('toast.message', '2 screenshot(s) now fall outside this entry.');
});

test('a correction that still covers every screenshot is confirmed without a warning', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    $organization->run(function () use ($entry): void {
        foreach (['2026-09-15T09:15:00Z', '2026-09-15T09:45:00Z'] as $capturedAt) {
            Screenshot::factory()->create([
                'time_entry_id' => $entry->id,
                'captured_at'   => CarbonImmutable::parse($capturedAt),
            ]);
        }
    });

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Time entry updated.');
});

test('an entry keeps its retired jira task on update, but no other entry can switch to it', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $retired      = $organization->run(fn() => Task::factory()->retiredFromJira()->create(['project_id' => $project->id]));
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z', $retired);
    $other        = editTimeEntryFor($organization, $member, $project, '2026-09-15T12:00:00Z', '2026-09-15T13:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, ['task_id' => $retired->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $other), timeEntryUpdatePayload($project, $other, [
            'started_at' => '2026-09-15T12:00:00.000Z',
            'ended_at'   => '2026-09-15T12:30:00.000Z',
            'task_id'    => $retired->id,
        ]))
        ->assertSessionHasErrors(['task_id' => 'Pick a task that belongs to the selected project.']);

    expect($organization->run(fn() => $entry->fresh()->task_id))->toBe($retired->id)
        ->and($organization->run(fn() => $other->fresh()->task_id))->toBeNull();
});

test('an edit that keeps the times leaves the time of deleted screencasts removed', function (Closure $changes): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = timeEntryUpdateEntryWithDeletedCapture($organization, $member, $project);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T10:00:00.000Z',
            'ended_at'   => '2026-09-15T11:00:00.000Z',
            ...$changes($organization, $member, $project),
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($entry): void {
        $fresh = TimeEntry::query()->findOrFail($entry->id);

        expect($fresh->tracked_seconds)->toBe(3000)
            ->and($fresh->captured_seconds)->toBe(3600);
    });
})->with([
    'another task'    => [fn(Organization $organization, User $member, Project $project): array => ['task_id' => $organization->run(fn() => editTimeTaskFor($project, 'Discovery'))->id]],
    'another project' => [function (Organization $organization, User $member): array {
        $other = editTimeProjectFor($organization, $member, 'Acme: Website');

        return ['project_id' => $other->id, 'task_id' => $organization->run(fn() => editTimeTaskFor($other))->id];
    }],
    'another reason' => [fn(): array => ['reason' => 'Picked the wrong label']],
]);

test('a new range keeps out the time of the deleted screencasts it still covers', function (string $endedAt, int $trackedSeconds): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = timeEntryUpdateEntryWithDeletedCapture($organization, $member, $project);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T10:00:00.000Z',
            'ended_at'   => $endedAt,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->findOrFail($entry->id)->tracked_seconds)->toBe($trackedSeconds));
})->with([
    'extended past the deleted capture'      => ['2026-09-15T11:30:00.000Z', 4800],
    'shortened with the capture still in it' => ['2026-09-15T10:45:00.000Z', 2100],
    'shortened before the deleted capture'   => ['2026-09-15T10:20:00.000Z', 1200],
]);

test('a new range counts its full length when none of its screencasts were deleted', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z');

    $organization->run(fn() => Screenshot::factory()->lasting(600)->create([
        'time_entry_id' => $entry->id,
        'captured_at'   => '2026-09-15T10:30:00Z',
    ]));

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T10:00:00.000Z',
            'ended_at'   => '2026-09-15T10:40:00.000Z',
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->findOrFail($entry->id)->tracked_seconds)->toBe(2400));
});

test('a new range keeps out a deleted capture taken on two displays once', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = timeEntryUpdateEntryWithDeletedCapture($organization, $member, $project, displays: 2);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T10:00:00.000Z',
            'ended_at'   => '2026-09-15T11:30:00.000Z',
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->findOrFail($entry->id)->tracked_seconds)->toBe(4800));
});
