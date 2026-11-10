<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Models\TimeEntry;
use App\Models\TrackingSessionPeriod;
use Illuminate\Support\Collection;

class ResolveUnsyncedSeconds
{
    /**
     * Time reported by the tracker for each open period but not yet folded into its entry.
     *
     * @param  Collection<int, TimeEntry> $entries
     * @return array<int, int>
     */
    public function handle(Collection $entries): array
    {
        $runningIds = $entries
            ->filter(fn(TimeEntry $entry): bool => $entry->isRunning())
            ->pluck('id')
            ->all();

        if ($runningIds === []) {
            return [];
        }

        $seconds = [];

        TrackingSessionPeriod::query()
            ->whereNull('ended_at')
            ->whereIn('time_entry_id', $runningIds)
            ->with('trackingSession:id,unsynced_elapsed_ms')
            ->get()
            ->each(function (TrackingSessionPeriod $period) use (&$seconds): void {
                $seconds[(int) $period->time_entry_id] = intdiv((int) $period->trackingSession->unsynced_elapsed_ms, 1000);
            });

        return $seconds;
    }
}
