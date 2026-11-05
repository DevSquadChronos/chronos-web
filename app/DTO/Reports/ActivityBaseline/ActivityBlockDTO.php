<?php

declare(strict_types = 1);

namespace App\DTO\Reports\ActivityBaseline;

/**
 * One fixed 10-minute block of a person's tracked time, in that person's local date and time.
 */
class ActivityBlockDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly int $bucket,
        public readonly string $date,
        public readonly string $start,
        public readonly string $end,
        public readonly int $activitySum,
        public readonly int $minutes,
    ) {}

    public function activity(): int
    {
        return (int) round($this->activitySum / $this->minutes);
    }
}
