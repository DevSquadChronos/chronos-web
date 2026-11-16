<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

class ManualTimeRowDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly int $manualSeconds,
        public readonly int $trackedSeconds,
        public readonly float $share,
        public readonly bool $isHighManual,
        public readonly int $edits,
    ) {}

    /**
     * @return array{userId: int, name: string, manualSeconds: int, trackedSeconds: int, share: float, isHighManual: bool, edits: int}
     */
    public function toArray(): array
    {
        return [
            'userId'         => $this->userId,
            'name'           => $this->name,
            'manualSeconds'  => $this->manualSeconds,
            'trackedSeconds' => $this->trackedSeconds,
            'share'          => $this->share,
            'isHighManual'   => $this->isHighManual,
            'edits'          => $this->edits,
        ];
    }
}
