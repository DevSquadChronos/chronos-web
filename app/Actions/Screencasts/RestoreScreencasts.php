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

class RestoreScreencasts
{
    public const int WINDOW_SECONDS = 60;

    /**
     * @param array<int, int> $ids
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, User $owner, array $ids): int
    {
        return DB::transaction(function () use ($actor, $owner, $ids): int {
            $screenshots = $this->wholeMoments($this->recentlyTrashed()->whereIn('id', $ids)->lockForUpdate()->get());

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
                $restoredSeconds = (int) Cache::pull(self::removedSecondsKey($entryScreenshots), $this->momentSeconds($entryScreenshots));

                $entry->tracked_seconds = $entry->isManuallyAdjusted()
                    ? min($entry->captured_seconds, $entry->tracked_seconds + $restoredSeconds)
                    : max(0, $entry->captured_seconds - ($discarded[$entry->id] ?? 0));
                $entry->save();
            }

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($owner->id, $organization->slug, TimeEntryAdjustmentAction::Updated);

            return $screenshots->groupBy(fn(Screenshot $screenshot): string => $this->momentKey($screenshot))->count();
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

    /**
     * @param Collection<int, Screenshot> $screenshots
     *
     * @return Collection<int, Screenshot>
     */
    private function wholeMoments(Collection $screenshots): Collection
    {
        if ($screenshots->isEmpty()) {
            return $screenshots;
        }

        $requestedMoments = $screenshots->map(fn(Screenshot $screenshot): string => $this->momentKey($screenshot))->unique();

        return $this->recentlyTrashed()
            ->whereIn('time_entry_id', $screenshots->pluck('time_entry_id')->unique()->all())
            ->whereIn('captured_at', $screenshots->pluck('captured_at')->unique()->all())
            ->lockForUpdate()
            ->get()
            ->filter(fn(Screenshot $screenshot): bool => $requestedMoments->contains($this->momentKey($screenshot)))
            ->values();
    }

    /** @param Collection<int, Screenshot> $screenshots */
    private function momentSeconds(Collection $screenshots): int
    {
        return (int) $screenshots
            ->groupBy(fn(Screenshot $screenshot): string => $this->momentKey($screenshot))
            ->sum(fn(Collection $moment): int => (int) $moment->max('duration_seconds'));
    }

    private function momentKey(Screenshot $screenshot): string
    {
        return $screenshot->time_entry_id . '|' . $screenshot->captured_at->toIso8601ZuluString();
    }
}
