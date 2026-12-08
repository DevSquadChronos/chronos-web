<?php

declare(strict_types = 1);

namespace App\Enums;

enum ScreencastTab: string
{
    case All         = 'all';
    case LowActivity = 'low_activity';
}
