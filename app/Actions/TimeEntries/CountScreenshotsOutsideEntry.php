<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Models\Screenshot;
use App\Models\TimeEntry;
use Illuminate\Contracts\Database\Eloquent\Builder;

class CountScreenshotsOutsideEntry
{
    public function handle(TimeEntry $entry): int
    {
        if ($entry->ended_at === null) {
            return 0;
        }

        return Screenshot::query()
            ->where('time_entry_id', $entry->id)
            ->where(function (Builder $query) use ($entry): void {
                $query
                    ->where('captured_at', '<', $entry->started_at)
                    ->orWhere('captured_at', '>', $entry->ended_at);
            })
            ->count();
    }
}
