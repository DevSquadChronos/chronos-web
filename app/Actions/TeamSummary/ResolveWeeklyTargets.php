<?php

declare(strict_types = 1);

namespace App\Actions\TeamSummary;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\TargetHourMode;
use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Support\TargetHours\DefaultDailyTarget;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;

/**
 * Each person's target for a window: the sum of their daily goal over the workdays
 * since they joined, less the PTO taken on each of those days (as Reports does).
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
            ->select(['user_id', 'default_target_minutes', 'expected_weekly_hours'])
            ->where('organization_id', $organization->id)
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        $monthTargets = [];

        MonthlyHourTarget::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('month', array_values(array_unique(array_map(fn(string $date) => $this->month($date), $workdays))))
            ->get()
            ->each(function (MonthlyHourTarget $target) use (&$monthTargets): void {
                $monthTargets[$target->user_id][$target->month->toDateString()] = $target;
            });

        $targets = [];

        foreach ($userIds as $userId) {
            $total          = 0.0;
            $membership     = $memberships[$userId] ?? null;
            $defaultMinutes = $membership instanceof OrganizationUser
                ? $membership->default_target_minutes ?? DefaultDailyTarget::fromWeeklyHours((float) ($membership->expected_weekly_hours ?? $organization->expectedWeeklyHours()))
                : DefaultDailyTarget::fromWeeklyHours($organization->expectedWeeklyHours());

            foreach ($workdays as $date) {
                if (isset($joinedDates[$userId]) && $date < $joinedDates[$userId]) {
                    continue;
                }

                $target  = $monthTargets[$userId][$this->month($date)] ?? null;
                $minutes = $target->target_minutes ?? $defaultMinutes;
                $goal    = $minutes * CarbonImmutable::SECONDS_PER_MINUTE / ($target?->mode === TargetHourMode::MonthTotal ? WorkdaysInMonth::count($target->month) : 1);

                $total += max(0.0, $goal - ($ptoSeconds[$userId][$date] ?? 0));
            }

            $targets[$userId] = (int) round($total);
        }

        return $targets;
    }

    private function month(string $date): string
    {
        return substr($date, 0, 7) . '-01';
    }
}
