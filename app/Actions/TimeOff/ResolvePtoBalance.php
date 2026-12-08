<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;

/**
 * Seconds of time off a member can still request in a calendar year: the organization's yearly
 * allowance minus the member's Pending and Approved requests whose local day falls in that
 * year. Declined and Cancelled requests are not live, so their hours come back. Null when the
 * organization sets no allowance.
 */
class ResolvePtoBalance
{
    public function handle(Organization $organization, User $member, int $year): ?int
    {
        $allowance = $organization->timeOffAllowanceSeconds();

        if ($allowance === null) {
            return null;
        }

        $used = (int) PtoRequest::query()
            ->live()
            ->where('user_id', $member->id)
            ->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"])
            ->sum('expected_seconds');

        return max(0, $allowance - $used);
    }
}
