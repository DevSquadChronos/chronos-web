<?php

declare(strict_types = 1);

namespace App\Support\TargetHours;

use Carbon\CarbonImmutable;

class WorkdaysInMonth
{
    public static function count(CarbonImmutable $month): int
    {
        $day   = $month->startOfMonth();
        $end   = $day->endOfMonth();
        $count = 0;

        while ($day <= $end) {
            if ($day->isWeekday()) {
                $count++;
            }

            $day = $day->addDay();
        }

        return $count;
    }
}
