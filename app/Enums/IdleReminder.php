<?php

declare(strict_types = 1);

namespace App\Enums;

enum IdleReminder: int
{
    case ThreeMinutes   = 3;
    case FiveMinutes    = 5;
    case TenMinutes     = 10;
    case FifteenMinutes = 15;

    public function label(): string
    {
        return match ($this) {
            self::ThreeMinutes   => __('After 3 minutes'),
            self::FiveMinutes    => __('After 5 minutes'),
            self::TenMinutes     => __('After 10 minutes'),
            self::FifteenMinutes => __('After 15 minutes'),
        };
    }
}
