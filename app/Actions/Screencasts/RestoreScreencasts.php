<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class RestoreScreencasts
{
    public const int WINDOW_SECONDS = 60;

    /**
     * @param array<int, int> $ids
     *
     * @throws AuthorizationException
     * @throws Throwable
     */
    public function handle(User $actor, User $owner, array $ids): int
    {
        return DB::transaction(function () use ($actor, $owner, $ids): int {
            $screenshots = Screenshot::wholeMoments(
                $this->recentlyTrashed()->whereIn('id', $ids)->lockForUpdate()->get(),
                $this->recentlyTrashed()->lockForUpdate(),
            );

            if ($screenshots->isEmpty()) {
                return 0;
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

            Screenshot::query()->onlyTrashed()->whereKey($screenshots->modelKeys())->restore();

            $discarded = Screenshot::discardedSecondsByEntry($screenshots->pluck('time_entry_id')->unique()->values()->all());

            foreach ($screenshots->groupBy('time_entry_id') as $entryScreenshots) {
                $entry           = $entryScreenshots->firstOrFail()->timeEntry;
                $removedSeconds  = (int) Cache::pull(self::removedSecondsKey($entryScreenshots), Screenshot::momentSeconds($entryScreenshots));
                $insideEntry     = $entryScreenshots->filter(fn(Screenshot $screenshot): bool => is_null($entry->ended_at) || $screenshot->captured_at->betweenIncluded($entry->started_at, $entry->ended_at));
                $restoredSeconds = min($removedSeconds, Screenshot::momentSeconds($insideEntry));

                $entry->tracked_seconds = $entry->isManuallyAdjusted()
                    ? min($entry->captured_seconds, $entry->tracked_seconds + $restoredSeconds)
                    : max(0, $entry->captured_seconds - data_get($discarded, $entry->id, 0));
                $entry->save();
            }

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($owner->id, $organization->slug, TimeEntryAdjustmentAction::Updated);

            return Screenshot::momentCount($screenshots);
        });
    }

    /** @param Collection<int, Screenshot> $screenshots */
    public static function removedSecondsKey(Collection $screenshots): string
    {
        $ids = $screenshots->modelKeys();
        sort($ids);

        return 'screencasts:removed-seconds:' . hash('sha256', implode(',', $ids));
    }

    /** @return Builder<Screenshot> */
    private function recentlyTrashed(): Builder
    {
        return Screenshot::query()
            ->onlyTrashed()
            ->with('timeEntry')
            ->where('deleted_at', '>=', now()->subSeconds(self::WINDOW_SECONDS));
    }
}
