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
        $timezone = tenant()->resolvedTimezone();
        $from     = CarbonImmutable::now($timezone)->startOfDay()->utc();

        return TimeEntry::query()
            ->pto()
            ->where('started_at', '>=', $from->format(new TimeEntry()->getDateFormat()))
            ->with('user:id,name')
            ->orderBy('started_at')
            ->orderBy('id')
            ->lazy(self::LIMIT)
            ->take(self::LIMIT)
            ->collect()
            ->values();
    }
}
