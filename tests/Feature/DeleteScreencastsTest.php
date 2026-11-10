<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\actingAs;

test('deleting a screenshot removes its time from the entry hours of record', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);

        expect($screenshot->fresh()->trashed())->toBeTrue()
            ->and($entry->fresh()->tracked_seconds)->toBe(3000)
            ->and($entry->fresh()->captured_seconds)->toBe(3600);
    });
});

test('removing more time than the entry holds floors the hours of record at zero', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(300)->onDay(Carbon::today())->create();

        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        $result = app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);

        expect($entry->fresh()->tracked_seconds)->toBe(0)
            ->and($result['seconds'])->toBe(300);
    });
});

test('deleting an already deleted screenshot does not remove its time twice', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);
        app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);

        expect($entry->fresh()->tracked_seconds)->toBe(3000);
    });
});

test('deleting a screenshot notifies the entry owner', function (): void {
    $user = User::factory()->withOrganization()->create();

    Event::fake([TimeEntryChanged::class]);

    $user->currentOrganization->run(function () use ($user): void {
        $entry      = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);

        Event::assertDispatchedTimes(TimeEntryChanged::class, 1);
        Event::assertDispatched(
            TimeEntryChanged::class,
            fn(TimeEntryChanged $event): bool => $event->userId === $user->id
                && $event->organizationSlug === $user->currentOrganization->slug
                && $event->action === TimeEntryAdjustmentAction::Updated,
        );
    });
});

test('deleting an already deleted screenshot notifies nobody', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry      = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'deleted_at' => now()]);

        Event::fake([TimeEntryChanged::class]);

        app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);

        Event::assertNotDispatched(TimeEntryChanged::class);
    });
});

test('deleting many screenshots updates each entry once and notifies the owner once', function (): void {
    $owner = User::factory()->withOrganization()->create();

    Event::fake([TimeEntryChanged::class]);

    $owner->currentOrganization->run(function () use ($owner): void {
        $first  = TimeEntry::factory()->forUser($owner->id)->lasting(3600)->onDay(Carbon::today())->create();
        $second = TimeEntry::factory()->forUser($owner->id)->lasting(3600)->onDay(Carbon::today())->create();

        $screenshots = [
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $first->id, 'captured_at' => now()->subMinutes(20)]),
            Screenshot::factory()->lasting(300)->create(['time_entry_id' => $first->id, 'captured_at' => now()->subMinutes(10)]),
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $second->id]),
        ];

        app(DeleteScreencasts::class)->handle($owner, $owner, array_map(fn(Screenshot $screenshot): int => $screenshot->id, $screenshots));

        expect($first->fresh()->tracked_seconds)->toBe(2700)
            ->and($second->fresh()->tracked_seconds)->toBe(3000)
            ->and(Screenshot::query()->count())->toBe(0);

        Event::assertDispatchedTimes(TimeEntryChanged::class, 1);
        Event::assertDispatched(TimeEntryChanged::class, fn(TimeEntryChanged $event): bool => $event->userId === $owner->id);
    });
});

/** @return array{0: Screenshot, 1: Screenshot} */
function deleteScreencastsTwoDisplayMoment(TimeEntry $entry, string $capturedAt = '2026-09-16T10:00:00Z'): array
{
    return [
        Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => $capturedAt, 'display_index' => 0]),
        Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => $capturedAt, 'display_index' => 1]),
    ];
}

test('deleting a two display capture removes its interval once', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        [$first, $second] = deleteScreencastsTwoDisplayMoment($entry);

        $result = app(DeleteScreencasts::class)->handle($user, $user, [$first->id, $second->id]);

        expect($entry->fresh()->tracked_seconds)->toBe(3000)
            ->and($result)->toBe(['ids' => [$first->id, $second->id], 'count' => 1, 'seconds' => 600]);
    });
});

test('deleting one display of a capture deletes the whole capture moment', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        [$first, $second] = deleteScreencastsTwoDisplayMoment($entry);

        app(DeleteScreencasts::class)->handle($user, $user, [$first->id]);

        expect($first->fresh()->trashed())->toBeTrue()
            ->and($second->fresh()->trashed())->toBeTrue()
            ->and($entry->fresh()->tracked_seconds)->toBe(3000);
    });
});

test('the delete response flashes the deleted ids, capture count and removed seconds', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    [$first, $second] = $organization->run(function () use ($user) {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        return deleteScreencastsTwoDisplayMoment($entry);
    });

    actingAs($user)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$first->id]])
        ->assertRedirect()
        ->assertInertiaFlash('screencastsDeleted.ids', [$first->id, $second->id])
        ->assertInertiaFlash('screencastsDeleted.count', 1)
        ->assertInertiaFlash('screencastsDeleted.seconds', 600);
});

test('already deleted screenshots are skipped and not counted', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry   = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $trashed = Screenshot::factory()->lasting(600)->deleted()->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-16T09:00:00Z']);
        $active  = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-16T10:00:00Z']);

        $result = app(DeleteScreencasts::class)->handle($user, $user, [$trashed->id, $active->id]);

        expect($result)->toBe(['ids' => [$active->id], 'count' => 1, 'seconds' => 600])
            ->and($entry->fresh()->tracked_seconds)->toBe(3000);
    });
});

test('deleting more than 500 ids is rejected', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->delete(screencastsDestroyUrl($user->currentOrganization), ['ids' => range(1, 501)])
        ->assertSessionHasErrors('ids');
});

test('deleting a screenshot id from another organization is rejected', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create();

    $foreign = $other->currentOrganization->run(function () use ($other) {
        $entry = TimeEntry::factory()->forUser($other->id)->lasting(3600)->onDay(Carbon::today())->create();

        return Screenshot::factory()->create(['time_entry_id' => $entry->id]);
    });

    actingAs($user)
        ->delete(screencastsDestroyUrl($user->currentOrganization), ['ids' => [$foreign->id]])
        ->assertSessionHasErrors('ids.0');

    $other->currentOrganization->run(fn() => expect($foreign->fresh()->trashed())->toBeFalse());
});
