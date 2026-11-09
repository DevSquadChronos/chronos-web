<?php

declare(strict_types = 1);

namespace App\Enums;

/**
 * What happens when a timebox's time is up.
 */
enum TimeboxLimitAction: string
{
    case Notify         = 'notify';
    case NotifyAndPause = 'notify_and_pause';

    public function pausesTimer(): bool
    {
        return $this === self::NotifyAndPause;
    }
}
