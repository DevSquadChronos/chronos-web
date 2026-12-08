<?php

declare(strict_types = 1);

namespace App\Enums;

enum OverworkSignal: string
{
    case Over45h    = 'over45h';
    case Weekends   = 'weekends';
    case LateNights = 'lateNights';

    public function label(): string
    {
        return match ($this) {
            self::Over45h    => __('people over 45h in a week'),
            self::Weekends   => __('tracked time on weekends'),
            self::LateNights => __('regularly working after 9 pm'),
        };
    }
}
