<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Enums\MonitoringScope;
use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travel;

function screencastsRestoreUrl(Organization $organization): string
{
    return route('screencasts.restore', ['organization' => $organization->slug]);
}

/** @return array{entry: TimeEntry, screenshots: array<int, Screenshot>} */
function restoreScreencastsDeletedMoment(Organization $organization, User $owner, int $displays = 1, ?User $actor = null): array
{
    return $organization->run(function () use ($owner, $displays, $actor): array {
        $entry = TimeEntry::factory()->forUser($owner->id)->lasting(3600)->create(['started_at' => '2026-09-16T10:00:00Z', 'ended_at' => '2026-09-16T11:00:00Z']);

        $screenshots = array_map(
            fn(int $displayIndex): Screenshot => Screenshot::factory()->lasting(600)->create([
                'time_entry_id' => $entry->id,
                'captured_at'   => '2026-09-16T10:00:00Z',
                'display_index' => $displayIndex,
            ]),
            range(0, $displays - 1),
        );

        app(DeleteScreencasts::class)->handle($actor ?? $owner, $owner, [$screenshots[0]->id]);

        return ['entry' => $entry, 'screenshots' => $screenshots];
    });
}

/** @return array{entry: TimeEntry, screenshots: array<int, Screenshot>}
 * @throws Exception
 */
function restoreScreencastsEntryWithDeletedCaptures(Organization $organization, User $owner, string ...$capturedAt): array
{
    return $organization->run(function () use ($owner, $capturedAt): array {
        $entry = TimeEntry::factory()->forUser($owner->id)->create([
            'started_at'       => '2026-09-16T10:00:00Z',
            'ended_at'         => '2026-09-16T11:00:00Z',
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        $screenshots = array_map(function (string $at) use ($entry, $owner): Screenshot {
            $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => $at]);

            app(DeleteScreencasts::class)->handle($owner, $owner, [$screenshot->id]);

            return $screenshot;
        }, $capturedAt);

        return ['entry' => $entry->fresh(), 'screenshots' => $screenshots];
    });
}

/** @param array<string, mixed> $changes
 * @throws Exception
 */
function restoreScreencastsEditEntry(Organization $organization, User $owner, TimeEntry $entry, array $changes): void
{
    $organization->run(fn() => app(UpdateTimeEntry::class)->handle($entry, $owner, [
        'started_at'     => CarbonImmutable::parse($entry->started_at),
        'ended_at'       => CarbonImmutable::parse($entry->ended_at),
        'project_id'     => $entry->project_id,
        'task_id'        => $entry->task_id,
        'new_task_title' => null,
        'reason'         => 'Picked the wrong label',
        ...$changes,
    ]));
}

/** @param array<int, Screenshot> $screenshots */
function restoreScreencastsIds(array $screenshots): array
{
    return array_map(fn(Screenshot $screenshot): int => $screenshot->id, $screenshots);
}

test('restoring just deleted screencasts brings them back with their time', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner);

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', '1 screencast restored.');

    $organization->run(function () use ($entry, $screenshots): void {
        expect($screenshots[0]->fresh()->trashed())->toBeFalse()
            ->and($entry->fresh()->tracked_seconds)->toBe(3600);
    });
});

test('restored time never exceeds the captured seconds', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner);

    $organization->run(fn() => $entry->forceFill(['tracked_seconds' => 3300])->save());

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect();

    $organization->run(fn() => expect($entry->fresh()->tracked_seconds)->toBe(3600));
});

test('restoring puts back only the time the delete removed from a manually adjusted entry and recomputes a tracked one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$capped, $full, $ids] = $organization->run(function () use ($owner): array {
        $capped = TimeEntry::factory()->forUser($owner->id)->lasting(3600)->manuallyAdjusted()->create(['started_at' => '2026-09-16T10:00:00Z', 'ended_at' => '2026-09-16T11:00:00Z', 'tracked_seconds' => 600]);
        $full   = TimeEntry::factory()->forUser($owner->id)->lasting(3600)->create(['started_at' => '2026-09-16T11:00:00Z', 'ended_at' => '2026-09-16T12:00:00Z']);

        $ids = [
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $capped->id, 'captured_at' => '2026-09-16T10:00:00Z'])->id,
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $capped->id, 'captured_at' => '2026-09-16T10:10:00Z'])->id,
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $full->id, 'captured_at' => '2026-09-16T11:00:00Z'])->id,
        ];

        $result = app(DeleteScreencasts::class)->handle($owner, $owner, $ids);

        expect($result['seconds'])->toBe(1200)
            ->and($capped->fresh()->tracked_seconds)->toBe(0)
            ->and($full->fresh()->tracked_seconds)->toBe(3000);

        return [$capped, $full, $ids];
    });

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => $ids])
        ->assertRedirect();

    $organization->run(function () use ($capped, $full): void {
        expect($capped->fresh()->tracked_seconds)->toBe(600)
            ->and($full->fresh()->tracked_seconds)->toBe(3600);
    });
});

test('restoring a manually adjusted entry without a recorded removal falls back to the capture interval once per moment', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $entry = $organization->run(fn() => TimeEntry::factory()->forUser($owner->id)->lasting(3600)->manuallyAdjusted()->create(['started_at' => '2026-09-16T10:00:00Z', 'ended_at' => '2026-09-16T11:00:00Z', 'tracked_seconds' => 1800]));

    $screenshots = $organization->run(function () use ($owner, $entry): array {
        $screenshots = [
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-16T10:00:00Z', 'display_index' => 0]),
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-16T10:00:00Z', 'display_index' => 1]),
        ];

        app(DeleteScreencasts::class)->handle($owner, $owner, [$screenshots[0]->id]);

        return $screenshots;
    });

    Cache::flush();

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect();

    $organization->run(fn() => expect($entry->fresh()->tracked_seconds)->toBe(1800));
});

test('restoring keeps out the time of the entry screencasts that stay deleted', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner);

    $organization->run(function () use ($entry): void {
        Screenshot::factory()->lasting(600)->deleted()->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-16T11:00:00Z']);
        $entry->forceFill(['tracked_seconds' => 2400])->save();
    });

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect();

    $organization->run(fn() => expect($entry->fresh()->tracked_seconds)->toBe(3000));
});

test('restoring twice adds the time back once', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner);

    $organization->run(fn() => $entry->forceFill(['tracked_seconds' => 1000, 'manually_adjusted_at' => now()])->save());

    actingAs($owner)->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])->assertRedirect();
    actingAs($owner)->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])->assertRedirect();

    $organization->run(fn() => expect($entry->fresh()->tracked_seconds)->toBe(1600));
});

test('screencasts deleted more than a minute ago are not restored', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner);

    travel(61)->seconds();

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect()
        ->assertInertiaFlashMissing('toast');

    $organization->run(function () use ($entry, $screenshots): void {
        expect($screenshots[0]->fresh()->trashed())->toBeTrue()
            ->and($entry->fresh()->tracked_seconds)->toBe(3000);
    });
});

test('restoring a two display capture adds its interval back once', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner, displays: 2);

    $organization->run(fn() => expect($entry->fresh()->tracked_seconds)->toBe(3000));

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => [$screenshots[0]->id]])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', '1 screencast restored.');

    $organization->run(function () use ($entry, $screenshots): void {
        expect($screenshots[0]->fresh()->trashed())->toBeFalse()
            ->and($screenshots[1]->fresh()->trashed())->toBeFalse()
            ->and($entry->fresh()->tracked_seconds)->toBe(3600);
    });
});

test('restoring after the entry was shortened gives back no time for a screencast now outside it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => [, $outside]] = restoreScreencastsEntryWithDeletedCaptures($organization, $owner, '2026-09-16T10:10:00Z', '2026-09-16T10:40:00Z');

    restoreScreencastsEditEntry($organization, $owner, $entry, ['ended_at' => CarbonImmutable::parse('2026-09-16T10:30:00Z')]);

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => [$outside->id]])
        ->assertRedirect();

    $organization->run(function () use ($entry, $outside): void {
        expect($outside->fresh()->trashed())->toBeFalse()
            ->and($entry->fresh()->tracked_seconds)->toBe(1200);
    });
});

test('restoring after a task only edit gives the deleted time back once', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['entry' => $entry, 'screenshots' => $screenshots] = restoreScreencastsEntryWithDeletedCaptures($organization, $owner, '2026-09-16T10:30:00Z');

    $task = $organization->run(fn() => Task::factory()->create(['project_id' => $entry->project_id]));

    restoreScreencastsEditEntry($organization, $owner, $entry, ['task_id' => $task->id]);

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect();

    $organization->run(fn() => expect($entry->fresh()->tracked_seconds)->toBe(3600));
});

test('a member cannot restore when members may not delete screencasts', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    ['screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $member, actor: $owner);

    $organization->run(fn() => new MonitoringSetting()
        ->forceFill([
            'scope_type'                     => MonitoringScope::Organization,
            'scope_id'                       => tenant()->getTenantKey(),
            'members_can_delete_screenshots' => false,
        ])
        ->save());

    actingAs($member)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertForbidden();

    $organization->run(fn() => expect($screenshots[0]->fresh()->trashed())->toBeTrue());
});

test('restoring screencasts of another member than the managed one is forbidden', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $colleague    = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $other        = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    ['screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $colleague, actor: $owner);

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots), 'member' => $other->id])
        ->assertForbidden();

    $organization->run(fn() => expect($screenshots[0]->fresh()->trashed())->toBeTrue());
});

test('restoring screencasts notifies the entry owner', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    ['screenshots' => $screenshots] = restoreScreencastsDeletedMoment($organization, $owner);

    Event::fake([TimeEntryChanged::class]);

    actingAs($owner)
        ->post(screencastsRestoreUrl($organization), ['ids' => restoreScreencastsIds($screenshots)])
        ->assertRedirect();

    Event::assertDispatchedTimes(TimeEntryChanged::class, 1);
    Event::assertDispatched(
        TimeEntryChanged::class,
        fn(TimeEntryChanged $event): bool => $event->userId === $owner->id
            && $event->organizationSlug === $organization->slug
            && $event->action === TimeEntryAdjustmentAction::Updated,
    );
});

test('restore requires ids and caps them at 500', function (array $payload): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->post(screencastsRestoreUrl($owner->currentOrganization), $payload)
        ->assertSessionHasErrors('ids');
})->with([
    'missing'  => [[]],
    'too many' => [['ids' => range(1, 501)]],
]);
