<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;

/**
 * Data seam for the "Time in meetings" table.
 *
 * There is no meeting data source yet, so the result is unavailable. The ticket that adds the source
 * replaces the body and keeps this contract:
 *
 * - every given user id is a key of the result: seconds for people whose meetings could be read (0 when
 *   they had none), `null` for people without usable meeting data;
 * - only meetings that have a call link count, clipped to the window, overlapping meetings count once;
 * - only the given people are read;
 * - the result is `null` when nobody given has meeting data.
 */
class MeasureMeetingTime
{
    /**
     * @param array<int, int> $userIds
     * @return ?array<int, ?int>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): ?array
    {
        return null;
    }
}
