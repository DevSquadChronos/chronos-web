<?php

declare(strict_types = 1);

namespace App\Enums;

enum DashboardWidget: string
{
    case TotalTracked   = 'totalTracked';
    case DailyAverage   = 'dailyAverage';
    case ActiveProjects = 'activeProjects';
    case Screenshots    = 'screenshots';
    case HoursPerDay    = 'hoursPerDay';
    case TimeByProject  = 'timeByProject';
    case TimeByRole     = 'timeByRole';

    /** @return array<int, string> */
    public static function slots(): array
    {
        return array_column(self::cases(), 'value');
    }
}
