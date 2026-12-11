<?php

declare(strict_types = 1);

namespace App\Enums;

enum ScreenshotInterval: int
{
    case FiveMinutes    = 5;
    case TenMinutes     = 10;
    case FifteenMinutes = 15;

    public function label(): string
    {
        return match ($this) {
            self::FiveMinutes    => __('Every 5 minutes'),
            self::TenMinutes     => __('Every 10 minutes'),
            self::FifteenMinutes => __('Every 15 minutes'),
        };
    }
}
