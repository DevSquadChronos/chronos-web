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

        app(DeleteScreencasts::class)->handle($user, $user, [$screenshot->id]);

        expect($entry->fresh()->tracked_seconds)->toBe(0);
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
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $first->id]),
            Screenshot::factory()->lasting(300)->create(['time_entry_id' => $first->id]),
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
