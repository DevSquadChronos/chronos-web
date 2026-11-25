<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Days off from today on, whatever their origin: approved requests and integration-API PTO
 * both end up as PTO time entries, so one query covers them.
 */
class ListUpcomingTimeOff
{
    public const int LIMIT = 50;

    /** @return Collection<int, TimeEntry> */
    public function handle(): Collection
    {
        // One day before UTC today covers every timezone's "today"; the exact cut is applied per person below.
        $from = CarbonImmutable::now('UTC')->subDay()->startOfDay();

        return TimeEntry::query()
            ->pto()
            ->where('started_at', '>=', $from->format(new TimeEntry()->getDateFormat()))
            ->with('user:id,name,timezone')
            ->orderBy('started_at')
            ->orderBy('id')
            ->lazy(self::LIMIT)
            ->filter(function (TimeEntry $entry): bool {
                $timezone = $entry->user->resolvedTimezone();

                return $entry->started_at->setTimezone($timezone)->toDateString() >= CarbonImmutable::now($timezone)->toDateString();
            })
            ->take(self::LIMIT)
            ->collect()
            ->values();
    }
}
