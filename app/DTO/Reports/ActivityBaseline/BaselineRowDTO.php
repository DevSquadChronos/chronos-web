<?php

declare(strict_types = 1);

namespace App\DTO\Reports\ActivityBaseline;

class BaselineRowDTO
{
    /**
     * @param list<FlaggedPeriodDTO> $flaggedPeriods
     * @param list<DailyActivityDTO> $days
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly ?string $avatar,
        public readonly string $timezone,
        public readonly ?int $activity,
        public readonly UsualLevelDTO $usual,
        public readonly array $flaggedPeriods,
        public readonly array $days,
        public readonly bool $canViewScreencasts,
    ) {}

    public function vsUsual(): ?int
    {
        return $this->activity === null || $this->usual->usual === null ? null : $this->activity - $this->usual->usual;
    }
}
