<?php

declare(strict_types = 1);

namespace App\Enums;

enum ScreencastView: string
{
    case Day   = 'day';
    case Week  = 'week';
    case Month = 'month';
    case Range = 'range';
}
