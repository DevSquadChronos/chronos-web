<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;

/**
 * Data seam for the "Time in meetings" table.
 *
 * The product has no calendar integration yet, so the source is unavailable. The data ticket replaces
 * the body and keeps this contract:
 *
 * - meeting seconds keyed by user id, people without meetings may be absent;
 * - only calendar events that have a call link count;
 * - events are clipped to the window and overlapping events count once;
 * - the given people only, filtered by organization_id;
 * - `null` means the source is unavailable.
 */
class MeasureMeetingTime
{
    /**
     * @param array<int, int> $userIds
     * @return ?array<int, int>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): ?array
    {
        return null;
    }
}
