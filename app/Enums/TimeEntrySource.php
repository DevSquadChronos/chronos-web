<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeEntrySource: string
{
    case Tracked = 'tracked';
    case Manual  = 'manual';
    case Pto     = 'pto';
}
