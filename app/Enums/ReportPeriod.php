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
            self::Yesterday => __('Yesterday'),
            self::ThisWeek  => __('This week'),
            self::LastWeek  => __('Last week'),
            self::ThisMonth => __('This month'),
            self::Range     => __('Date range'),
        };
    }
}
