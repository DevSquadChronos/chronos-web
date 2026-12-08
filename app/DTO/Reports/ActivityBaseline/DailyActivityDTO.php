<?php

declare(strict_types = 1);

namespace App\DTO\Reports\ActivityBaseline;

class DailyActivityDTO
{
    public function __construct(
        public readonly string $date,
        public readonly int $activity,
        public readonly bool $flagged,
    ) {}
}
