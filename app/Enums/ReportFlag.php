<?php

declare(strict_types = 1);

namespace App\Enums;

enum ReportFlag: string
{
    case BelowExpected = 'below-expected';
    case AboveExpected = 'above-expected';
    case LowActivity   = 'low-activity';
    case HighManual    = 'high-manual';

    public function label(): string
    {
        return match ($this) {
            self::BelowExpected => __('Below expected'),
            self::AboveExpected => __('Above expected'),
            self::LowActivity   => __('Low activity'),
            self::HighManual    => __('High manual'),
        };
    }
}
