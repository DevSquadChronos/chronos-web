<?php

declare(strict_types = 1);

namespace App\Enums;

enum OverviewExport: string
{
    case ActivitySummary = 'activity-summary';
    case HoursByDay      = 'hours-by-day';
}
