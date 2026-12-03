<?php

declare(strict_types = 1);

namespace App\Enums;

enum TeamSummaryFlag: string
{
    case NoTracking     = 'no-tracking';
    case BelowTarget    = 'below-target';
    case HighManualTime = 'high-manual-time';

    public function label(): string
    {
        return match ($this) {
            self::NoTracking     => __('No tracking'),
            self::BelowTarget    => __('Below target'),
            self::HighManualTime => __('High manual time'),
        };
    }
}
