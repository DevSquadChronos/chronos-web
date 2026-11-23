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

    public function label(): string
    {
        return match ($this) {
            self::Last7Days  => 'Last 7 days',
            self::Last2Weeks => 'Last 2 weeks',
            self::ThisMonth  => 'This month',
            self::Range      => 'Date range',
        };
    }
}
