<?php

declare(strict_types = 1);

namespace App\Enums;

enum OverviewSortColumn: string
{
    case Person   = 'person';
    case Tracked  = 'tracked';
    case Idle     = 'idle';
    case Activity = 'activity';
    case Manual   = 'manual';
    case Flags    = 'flags';
}
