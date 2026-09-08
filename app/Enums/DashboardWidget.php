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

    /** @return array<int, self> */
    public static function visibleIn(DashboardScope $scope): array
    {
        return array_values(array_filter(
            self::cases(),
            fn(self $widget) => $widget->availableIn($scope)
        ));
    }

    public function availableIn(DashboardScope $scope): bool
    {
        return match ($this) {
            self::ActiveProjects, self::TimeByRole                                                            => $scope !== DashboardScope::Self,
            self::TotalTracked, self::DailyAverage, self::Screenshots, self::HoursPerDay, self::TimeByProject => true,
        };
    }
}
