<?php

declare(strict_types = 1);

namespace App\DTO\Reports\ActivityBaseline;

class ActivityBlockDTO
{
    public function __construct(
        public readonly int $bucket,
        public readonly string $date,
        public readonly string $start,
        public readonly string $end,
        public readonly string $offset,
        public readonly int $activitySum,
        public readonly int $minutes,
    ) {}

    public function activity(): int
    {
        return (int) round($this->activitySum / $this->minutes);
    }
}
