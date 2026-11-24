<?php

declare(strict_types = 1);

namespace App\Enums;

enum SecurityPeriod: string
{
    case Last7Days  = 'last-7-days';
    case Last2Weeks = 'last-2-weeks';
    case ThisMonth  = 'this-month';
    case Range      = 'range';

    public static function default(): self
    {
        return self::Last7Days;
    }
}
