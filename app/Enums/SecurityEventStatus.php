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
            self::Open      => __('Open'),
            self::Reviewed  => __('Reviewed'),
            self::Dismissed => __('Dismissed'),
        };
    }

    public function toastMessage(): string
    {
        return match ($this) {
            self::Open      => __('Event reopened'),
            self::Reviewed  => __('Event marked as reviewed'),
            self::Dismissed => __('Event dismissed'),
        };
    }
}
