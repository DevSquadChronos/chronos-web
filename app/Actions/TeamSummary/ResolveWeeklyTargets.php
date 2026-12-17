<?php

declare(strict_types = 1);

namespace App\Actions\TeamSummary;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\PtoRequest;
use App\Support\TargetHours\DefaultDailyTarget;
use Carbon\CarbonImmutable;

/**
 * Each person's target for a window: the daily target their Work hours give, over the
 * workdays since they joined. A full day of PTO clears that day and part of a day takes
 * off only its own hours. Personal targets stay the person's own and are not used here.
 */
class ResolveWeeklyTargets
{
    /**
     * @param array<int, int> $userIds
     * @param array<int, array<string, int>> $ptoSeconds PTO seconds per user and date
     * @param array<int, string> $joinedDates
     * @return array<int, int> target seconds keyed by user id
     */
    public function handle(Organization $organization, array $userIds, DashboardWindowDTO $window, array $ptoSeconds, array $joinedDates): array
    {
        if ($userIds === []) {
            return [];
        }

        $workdays = array_column($window->endedWorkdays(), 'date');

        $memberships = OrganizationUser::query()
            ->select(['user_id', 'expected_weekly_hours'])
            ->where('organization_id', $organization->id)
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        $targets = [];

        foreach ($userIds as $userId) {
            $total       = 0;
            $membership  = $memberships[$userId] ?? null;
            $goalSeconds = ($membership instanceof OrganizationUser
                ? $membership->workHoursDailyTarget($organization)
                : DefaultDailyTarget::fromWeeklyHours($organization->expectedWeeklyHours())) * CarbonImmutable::SECONDS_PER_MINUTE;

            foreach ($workdays as $date) {
                if (isset($joinedDates[$userId]) && $date < $joinedDates[$userId]) {
                    continue;
                }

                $pto = $ptoSeconds[$userId][$date] ?? 0;

                $total += $pto >= PtoRequest::DAY_SECONDS ? 0 : max(0, $goalSeconds - $pto);
            }

            $targets[$userId] = $total;
        }

        return $targets;
    }
}
