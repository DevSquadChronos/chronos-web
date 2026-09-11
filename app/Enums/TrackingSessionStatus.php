<?php

declare(strict_types = 1);

namespace App\Enums;

enum TrackingSessionStatus: string
{
    case Running = 'running';
    case Paused  = 'paused';

    public function isRunning(): bool
    {
        return $this === self::Running;
    }
}
