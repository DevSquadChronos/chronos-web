<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

readonly class EstimateTaskDTO
{
    public function __construct(
        public string $key,
        public string $name,
        public int $projectId,
        public string $projectName,
        public ?float $estimatePoints,
        public int $trackedSeconds,
        public ?string $sprintId,
        public ?string $sprintName,
        public ?string $sprintStartedAt,
        public ?string $epicKey,
        public ?string $epicName,
    ) {}

    public function isPointed(): bool
    {
        return $this->estimatePoints > 0;
    }
}
