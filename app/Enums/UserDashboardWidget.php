<?php

declare(strict_types = 1);

namespace App\Enums;

enum UserDashboardWidget: string
{
    case Summary           = 'summary';
    case Timeline          = 'timeline';
    case RecentScreencasts = 'recentScreencasts';
    case TopProjects       = 'topProjects';
    case TopTasks          = 'topTasks';

    /** @return array<int, string> */
    public static function slots(): array
    {
        return array_column(self::cases(), 'value');
    }
}
