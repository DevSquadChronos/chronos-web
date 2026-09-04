<?php

declare(strict_types = 1);

namespace App\Enums;

enum TrackingSessionStatus: string
{
    case Running = 'running';
    case Paused  = 'paused';
    case Stopped = 'stopped';

    public function isStopped(): bool
    {
        return $this === self::Stopped;
    }

    public function isRunning(): bool
    {
        return $this === self::Running;
    }
}
