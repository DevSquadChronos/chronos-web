<?php

declare(strict_types = 1);

namespace App\Enums;

enum AlertType: string
{
    case Hourly   = 'hourly';
    case Estimate = 'estimate';
    case Idle     = 'idle';

    public function label(): string
    {
        return match ($this) {
            self::Hourly   => 'Hours on a task',
            self::Estimate => 'Task estimate',
            self::Idle     => 'Idle time',
        };
    }
}
