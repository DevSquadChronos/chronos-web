<?php

declare(strict_types = 1);

namespace App\DTO\TeamSummary;

use App\Enums\TeamSummaryFlag;

class TeamSummaryRowDTO
{
    /**
     * @param list<TeamSummaryFlag> $flags
     * @param array<string, int> $dailySeconds tracked seconds per date of the week, PTO excluded
     * @param array<string, int> $projectSeconds tracked seconds per project name
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly int $trackedSeconds,
        public readonly int $targetSeconds,
        public readonly array $flags = [],
        public readonly int $manualSeconds = 0,
        public readonly int $previousSeconds = 0,
        public readonly array $dailySeconds = [],
        public readonly array $projectSeconds = [],
    ) {}

    public function isFlagged(): bool
    {
        return $this->flags !== [];
    }
}
