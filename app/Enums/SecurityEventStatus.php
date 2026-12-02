<?php

declare(strict_types = 1);

namespace App\Enums;

enum SecurityEventStatus: string
{
    case Open      = 'open';
    case Reviewed  = 'reviewed';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open      => 'Open',
            self::Reviewed  => 'Reviewed',
            self::Dismissed => 'Dismissed',
        };
    }

    public function toastMessage(): string
    {
        return match ($this) {
            self::Open      => 'Event reopened',
            self::Reviewed  => 'Event marked as reviewed',
            self::Dismissed => 'Event dismissed',
        };
    }
}
