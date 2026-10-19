<?php

declare(strict_types = 1);

namespace App\Enums;

enum TeamDashboardWidget: string
{
    case Summary           = 'summary';
    case ComparePeople     = 'comparePeople';
    case UnusualActivity   = 'unusualActivity';
    case RecentScreencasts = 'recentScreencasts';
    case TopProjects       = 'topProjects';
    case TopTasks          = 'topTasks';

    public function group(): string
    {
        return match ($this) {
            self::Summary, self::ComparePeople, self::UnusualActivity => 'people',
            default                                                   => $this->value,
        };
    }

    /** @return array<int, string> */
    public static function slots(): array
    {
        return array_column(self::cases(), 'value');
    }
}
