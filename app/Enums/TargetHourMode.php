<?php

declare(strict_types = 1);

namespace App\Enums;

enum TargetHourMode: string
{
    case PerWorkday = 'per_workday';
    case MonthTotal = 'month_total';
}
