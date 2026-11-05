<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

/**
 * MOCK until the OS hub integration exists: this is placeholder data, not real sync state. It is the single place to
 * replace once a real source of "hours not yet in the OS hub" is available.
 *
 * The value only depends on the project id and its tracked time, so it is stable between loads: a third of the projects
 * have nothing pending, a third have half of their time pending and a third a quarter, always in whole minutes and
 * never above the tracked time.
 */
class ResolveProjectPendingSync
{
    private const int SECONDS_PER_MINUTE = 60;

    public function handle(int $projectId, int $trackedSeconds): int
    {
        $pending = match ($projectId % 3) {
            1       => intdiv($trackedSeconds, 2),
            2       => intdiv($trackedSeconds, 4),
            default => 0,
        };

        return intdiv($pending, self::SECONDS_PER_MINUTE) * self::SECONDS_PER_MINUTE;
    }
}
