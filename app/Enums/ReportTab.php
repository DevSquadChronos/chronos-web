<?php

declare(strict_types = 1);

namespace App\Enums;

enum ReportTab: string
{
    case Overview           = 'overview';
    case Today              = 'today';
    case ActivityBaseline   = 'activity-baseline';
    case AppsMeetings       = 'apps-meetings';
    case ManualTime         = 'manual-time';
    case PaidTimeOff        = 'paid-time-off';
    case Estimates          = 'estimates';
    case SuspiciousActivity = 'suspicious-activity';

    public static function default(): self
    {
        return self::Overview;
    }

    public function label(): string
    {
        return match ($this) {
            self::Overview           => 'Overview',
            self::Today              => 'Today',
            self::ActivityBaseline   => 'Activity baseline',
            self::AppsMeetings       => 'Apps & meetings',
            self::ManualTime         => 'Manual time',
            self::PaidTimeOff        => 'Paid time off',
            self::Estimates          => 'Estimates',
            self::SuspiciousActivity => 'Suspicious activity',
        };
    }
}
