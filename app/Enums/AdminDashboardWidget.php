<?php

declare(strict_types = 1);

namespace App\Enums;

enum AdminDashboardWidget: string
{
    case TotalTracked   = 'totalTracked';
    case DailyAverage   = 'dailyAverage';
    case ActiveProjects = 'activeProjects';
    case Screenshots    = 'screenshots';
    case IdleTime       = 'idleTime';
    case TeamMembers    = 'teamMembers';
    case HoursPerDay    = 'hoursPerDay';
    case TimeByProject  = 'timeByProject';
    case TeamActivity   = 'teamActivity';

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
            self::ActiveProjects, self::TeamMembers, self::TeamActivity                                                       => $scope !== DashboardScope::Self,
            self::TotalTracked, self::DailyAverage, self::Screenshots, self::IdleTime, self::HoursPerDay, self::TimeByProject => true,
        };
    }
}
