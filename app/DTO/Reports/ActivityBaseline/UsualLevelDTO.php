<?php

declare(strict_types = 1);

namespace App\DTO\Reports\ActivityBaseline;

class UsualLevelDTO
{
    public const int RANGE_POINTS = 8;

    public function __construct(
        public readonly int $userId,
        public readonly ?int $usual,
        public readonly int $trackedDays,
    ) {}

    public function low(): ?int
    {
        return $this->usual === null ? null : $this->usual - self::RANGE_POINTS;
    }

    public function high(): ?int
    {
        return $this->usual === null ? null : $this->usual + self::RANGE_POINTS;
    }
}
