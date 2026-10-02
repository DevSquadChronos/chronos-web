<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteScreencasts
{
    /**
     * Deletes the owner's screenshots with one update per time entry, one delete query and one notification.
     *
     * @param array<int, int> $ids
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, User $owner, array $ids): void
    {
        $screenshots = Screenshot::query()->with('timeEntry')->whereIn('id', $ids)->get();

        if ($screenshots->isEmpty()) {
            return;
        }

        throw_if(
            $screenshots->contains(fn(Screenshot $screenshot): bool => $screenshot->timeEntry->user_id !== $owner->id),
            AuthorizationException::class,
        );

        $screenshots
            ->unique(fn(Screenshot $screenshot): int => $screenshot->timeEntry->project_id)
            ->each(function (Screenshot $screenshot) use ($actor): void {
                Gate::forUser($actor)->authorize('manage', $screenshot);
            });

        DB::transaction(function () use ($owner, $screenshots): void {
            foreach ($screenshots->groupBy('time_entry_id') as $entryScreenshots) {
                $entry = $entryScreenshots->firstOrFail()->timeEntry;

                $entry->tracked_seconds = max(0, $entry->tracked_seconds - (int) $entryScreenshots->sum('duration_seconds'));
                $entry->save();
            }

            Screenshot::query()->whereKey($screenshots->modelKeys())->delete();

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($owner->id, $organization->slug, TimeEntryAdjustmentAction::Updated);
        });
    }
}
