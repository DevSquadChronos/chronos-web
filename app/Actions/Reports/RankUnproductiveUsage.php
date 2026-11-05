<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;

/**
 * Data seam for the "Unproductive apps & sites" chart.
 *
 * The product records no app or site usage and no productive/unproductive classification yet, so the
 * source is unavailable. The data ticket replaces the body and keeps this contract:
 *
 * - only apps and sites the workspace currently classifies as unproductive;
 * - one entry per app or site, merged across spellings;
 * - at most five entries, ordered by seconds descending then name;
 * - seconds clipped to the window, for the given people only, filtered by organization_id;
 * - `null` means the source is unavailable, `[]` means available with nothing found.
 */
class RankUnproductiveUsage
{
    /**
     * @param array<int, int> $userIds
     * @return ?array<int, array{key: string, kind: 'website'|'application', name: string, seconds: int}>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): ?array
    {
        return null;
    }
}
