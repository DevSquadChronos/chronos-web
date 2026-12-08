<?php

declare(strict_types = 1);

namespace App\Enums;

enum SecurityEventSeverity: int
{
    case High   = 3;
    case Medium = 2;
    case Low    = 1;

    public function label(): string
    {
        return match ($this) {
            self::High   => __('High'),
            self::Medium => __('Medium'),
            self::Low    => __('Low'),
        };
    }
}
