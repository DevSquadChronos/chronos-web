<?php

declare(strict_types = 1);

use App\Actions\Tracking\DeleteScreenshot;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;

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
