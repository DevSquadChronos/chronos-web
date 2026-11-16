<?php

declare(strict_types = 1);

namespace App\Enums;

enum ReportPeriod: string
{
    case Yesterday = 'yesterday';
    case ThisWeek  = 'this-week';
    case LastWeek  = 'last-week';
    case ThisMonth = 'this-month';
    case Range     = 'range';

    public static function default(): self
    {
        return self::LastWeek;
    }

    public function label(): string
    {
        return match ($this) {
            self::Yesterday => 'Yesterday',
            self::ThisWeek  => 'This week',
            self::LastWeek  => 'Last week',
            self::ThisMonth => 'This month',
            self::Range     => 'Date range',
        };
    }
}
