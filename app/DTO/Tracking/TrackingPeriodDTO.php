<?php

declare(strict_types = 1);

namespace App\DTO\Tracking;

use Carbon\CarbonImmutable;

class TrackingPeriodDTO
{
    public function __construct(
        public readonly CarbonImmutable $startedAt,
        public readonly ?CarbonImmutable $endedAt,
    ) {}

    /** @param array{started_at: string, ended_at?: ?string} $period */
    public static function fromArray(array $period): self
    {
        return new self(
            CarbonImmutable::parse($period['started_at']),
            isset($period['ended_at']) ? CarbonImmutable::parse($period['ended_at']) : null,
        );
    }

    public function isOpen(): bool
    {
        return !$this->endedAt instanceof CarbonImmutable;
    }
}
