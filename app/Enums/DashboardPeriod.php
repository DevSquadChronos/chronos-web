<?php

declare(strict_types = 1);

namespace App\Enums;

enum DashboardPeriod: string
{
    case Today      = 'today';
    case Yesterday  = 'yesterday';
    case Past7Days  = '7d';
    case Past30Days = '30d';
    case ThisWeek   = 'week';
    case ThisMonth  = 'month';
    case Range      = 'range';
}
