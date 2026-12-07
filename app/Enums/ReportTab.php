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
            self::Overview           => __('Overview'),
            self::Today              => __('Today'),
            self::ActivityBaseline   => __('Activity baseline'),
            self::AppsMeetings       => __('Apps & meetings'),
            self::ManualTime         => __('Manual time'),
            self::PaidTimeOff        => __('Paid time off'),
            self::Estimates          => __('Estimates'),
            self::SuspiciousActivity => __('Suspicious activity'),
        };
    }
}
