<?php

declare(strict_types = 1);

namespace App\DTO\Reports\ActivityBaseline;

class FlaggedPeriodDTO
{
    /** @param 'below'|'above' $direction */
    public function __construct(
        public readonly string $date,
        public readonly string $start,
        public readonly string $end,
        public readonly string $offset,
        public readonly int $activity,
        public readonly string $direction,
    ) {}
}
