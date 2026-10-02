<?php

declare(strict_types = 1);

use App\Actions\Tracking\DeleteScreenshot;
use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

test('deleting a screenshot removes its time from the entry hours of record', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreenshot::class)->handle($screenshot);

        expect($screenshot->fresh()->trashed())->toBeTrue()
            ->and($entry->fresh()->tracked_seconds)->toBe(3000)
            ->and($entry->fresh()->captured_seconds)->toBe(3600);
    });
});

test('removing more time than the entry holds floors the hours of record at zero', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(300)->onDay(Carbon::today())->create();

        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreenshot::class)->handle($screenshot);

        expect($entry->fresh()->tracked_seconds)->toBe(0);
    });
});

test('deleting an already deleted screenshot does not remove its time twice', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreenshot::class)->handle($screenshot);
        app(DeleteScreenshot::class)->handle($screenshot->fresh());

        expect($entry->fresh()->tracked_seconds)->toBe(3000);
    });
});

test('deleting a screenshot notifies the entry owner', function () {
    $user = User::factory()->withOrganization()->create();

    Event::fake([TimeEntryChanged::class]);

    $user->currentOrganization->run(function () use ($user) {
        $entry      = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id]);

        app(DeleteScreenshot::class)->handle($screenshot);

        Event::assertDispatchedTimes(TimeEntryChanged::class, 1);
        Event::assertDispatched(
            TimeEntryChanged::class,
            fn(TimeEntryChanged $event): bool => $event->userId === $user->id
                && $event->organizationSlug === $user->currentOrganization->slug
                && $event->action === TimeEntryAdjustmentAction::Updated,
        );
    });
});

test('deleting an already deleted screenshot notifies nobody', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        $entry      = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $screenshot = Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'deleted_at' => now()]);

        Event::fake([TimeEntryChanged::class]);

        app(DeleteScreenshot::class)->handle($screenshot);

        Event::assertNotDispatched(TimeEntryChanged::class);
    });
});
