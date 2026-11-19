<?php

declare(strict_types = 1);

namespace App\Enums;

enum TodayStatus: string
{
    case Working    = 'working';
    case Paused     = 'paused';
    case NotStarted = 'not_started';
    case TimeOff    = 'time_off';

    /**
     * People who are working or paused come first, then those who have not started, then those on time off.
     */
    public function group(): int
    {
        return match ($this) {
            self::Working, self::Paused => 0,
            self::NotStarted            => 1,
            self::TimeOff               => 2,
        };
    }
}
