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
            self::Over45h    => 'people over 45h in a week',
            self::Weekends   => 'tracked time on weekends',
            self::LateNights => 'regularly working after 9 pm',
        };
    }
}
