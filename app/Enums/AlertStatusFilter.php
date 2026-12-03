<?php

declare(strict_types = 1);

namespace App\Enums;

enum AlertStatusFilter: string
{
    case All    = 'all';
    case Active = 'active';
    case Paused = 'paused';

    /** Whether the listed alerts must be active; null lists every alert. */
    public function isActive(): ?bool
    {
        return match ($this) {
            self::Active => true,
            self::Paused => false,
            self::All    => null,
        };
    }
}
