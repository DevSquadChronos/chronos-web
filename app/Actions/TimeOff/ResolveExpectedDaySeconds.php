<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * How many seconds a member is expected to work on a local day: the weekly hours
 * (the member's own, else the organization's) spread over Monday to Friday, 0 on weekends.
 * Same schedule rule as MeasureTeamUtilization.
 */
class ResolveExpectedDaySeconds
{
    private const int WORKDAYS_PER_WEEK = 5;

    public function handle(Organization $organization, User $member, CarbonImmutable $date): int
    {
        if ($date->isWeekend()) {
            return 0;
        }

        $memberHours = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $member->id)
            ->value('expected_weekly_hours');

        $weeklyHours = $memberHours !== null ? (float) $memberHours : $organization->expectedWeeklyHours();

        return (int) round($weeklyHours / self::WORKDAYS_PER_WEEK * 3600);
    }
}
