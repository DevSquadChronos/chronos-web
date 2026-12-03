<?php

declare(strict_types = 1);

namespace App\Actions\TargetHours;

use App\Enums\TargetHourMode;
use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\TargetHours\DefaultDailyTarget;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;

class ResolveDailyGoal
{
    /** @return array{date: string, timezone: string, goalSecondsNumerator: int, goalSecondsDenominator: int, displayMinutes: int} */
    public function handle(User $user, Organization $organization): array
    {
        $timezone   = $user->resolvedTimezone();
        $today      = CarbonImmutable::now($timezone);
        $membership = OrganizationUser::query()
            ->forMember($organization, $user)
            ->active()
            ->firstOrFail();
        $target = MonthlyHourTarget::query()
            ->where('user_id', $user->id)
            ->whereDate('month', $today->startOfMonth()->toDateString())
            ->first();

        $defaultMinutes = $membership->default_target_minutes ?? DefaultDailyTarget::fromWeeklyHours((float) ($membership->expected_weekly_hours ?? $organization->expectedWeeklyHours()));
        $numerator      = $defaultMinutes * CarbonImmutable::SECONDS_PER_MINUTE;
        $denominator    = 1;

        if ($target !== null) {
            $numerator   = $target->target_minutes * CarbonImmutable::SECONDS_PER_MINUTE;
            $denominator = $target->mode === TargetHourMode::MonthTotal
                ? WorkdaysInMonth::count($target->month)
                : 1;
        }

        return [
            'date'                   => $today->toDateString(),
            'timezone'               => $timezone,
            'goalSecondsNumerator'   => $numerator,
            'goalSecondsDenominator' => $denominator,
            'displayMinutes'         => (int) round($numerator / $denominator / CarbonImmutable::SECONDS_PER_MINUTE),
        ];
    }
}
