<?php

declare(strict_types = 1);

namespace App\Actions\ExternalApi;

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The member's running timer that a range would collide with, if any.
 * A running entry covers only started_at to now, so a range that starts later never overlaps it.
 */
class FindRunningEntryOverlap
{
    public function handle(User $member, CarbonImmutable $start, CarbonImmutable $end): ?TimeEntry
    {
        if ($start->greaterThanOrEqualTo(CarbonImmutable::now())) {
            return null;
        }

        return TimeEntry::query()
            ->where('user_id', $member->id)
            ->whereNull('ended_at')
            ->where('started_at', '<', $end->format(new TimeEntry()->getDateFormat()))
            ->first();
    }
}
