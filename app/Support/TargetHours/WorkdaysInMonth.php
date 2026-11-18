<?php

declare(strict_types = 1);

namespace App\Support\TargetHours;

use Carbon\CarbonImmutable;

class WorkdaysInMonth
{
    public static function count(CarbonImmutable $month): int
    {
        return (int) $month->startOfMonth()->diffInWeekdays($month->startOfMonth()->addMonth());
    }
}
