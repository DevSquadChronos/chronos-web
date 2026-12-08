<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteScreencasts
{
    /**
     * @param array<int, int> $ids
     *
     * @return array{ids: array<int, int>, count: int, seconds: int}
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, User $owner, array $ids): array
    {
        $screenshots = Screenshot::wholeMoments(
            Screenshot::query()->with('timeEntry')->whereIn('id', $ids)->get(),
            Screenshot::query()->with('timeEntry'),
        );

        if ($screenshots->isEmpty()) {
            return ['ids' => [], 'count' => 0, 'seconds' => 0];
        }

        throw_if(
            $screenshots->contains(fn(Screenshot $screenshot): bool => $screenshot->timeEntry->user_id !== $owner->id),
            AuthorizationException::class,
        );

        $screenshots
            ->unique(fn(Screenshot $screenshot): int => $screenshot->timeEntry->project_id)
            ->each(function (Screenshot $screenshot) use ($actor): void {
                Gate::forUser($actor)->authorize('delete', $screenshot);
            });

        return DB::transaction(function () use ($owner, $screenshots): array {
            $removedSeconds = 0;

            foreach ($screenshots->groupBy('time_entry_id') as $entryScreenshots) {
                $entry   = $entryScreenshots->firstOrFail()->timeEntry;
                $seconds = Screenshot::momentSeconds($entryScreenshots);

                $entryRemovedSeconds = min($seconds, $entry->tracked_seconds);
                $removedSeconds += $entryRemovedSeconds;

                Cache::put(RestoreScreencasts::removedSecondsKey($entryScreenshots), $entryRemovedSeconds, RestoreScreencasts::WINDOW_SECONDS * 2);

                $entry->tracked_seconds = max(0, $entry->tracked_seconds - $seconds);
                $entry->save();
            }

            Screenshot::query()->whereKey($screenshots->modelKeys())->delete();

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($owner->id, $organization->slug, TimeEntryAdjustmentAction::Updated);

            return [
                'ids'     => array_values($screenshots->modelKeys()),
                'count'   => Screenshot::momentCount($screenshots),
                'seconds' => $removedSeconds,
            ];
        });
    }
}
