<?php

declare(strict_types = 1);

namespace App\Support\TargetHours;

use App\Models\OrganizationUser;
use Carbon\CarbonImmutable;

class DefaultDailyTarget
{
    private const int WORKDAYS_PER_WEEK = 5;

    private const int STEP_MINUTES = 30;

    /**
     * The daily target a member gets from their weekly hours: spread over the workdays,
     * rounded up to the next half hour and kept within the limits a personal target accepts.
     */
    public static function fromWeeklyHours(float $weeklyHours): int
    {
        $minutes = (int) ceil($weeklyHours * CarbonImmutable::MINUTES_PER_HOUR / self::WORKDAYS_PER_WEEK / self::STEP_MINUTES) * self::STEP_MINUTES;

        return min(OrganizationUser::MAX_TARGET_MINUTES, max(OrganizationUser::MIN_TARGET_MINUTES, $minutes));
    }
}
