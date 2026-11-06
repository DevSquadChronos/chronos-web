<?php

declare(strict_types = 1);

namespace App\Enums;

enum OverviewDayState: string
{
    case Expected   = 'expected';
    case Over       = 'over';
    case Short      = 'short';
    case Missing    = 'missing';
    case WeekendOff = 'weekend-off';
    case Pto        = 'pto';
    case InProgress = 'in-progress';
}
