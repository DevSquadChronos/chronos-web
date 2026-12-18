<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

use App\Enums\TodayStatus;
use Carbon\CarbonImmutable;

readonly class TodayRowDTO
{
    /**
     * @param  list<array{startedAt: CarbonImmutable, endedAt: CarbonImmutable, label: string, isPto: bool, manualSpans: list<array{startedAt: string, endedAt: string}>}>  $bands
     */
    public function __construct(
        public int $userId,
        public string $name,
        public ?string $avatar,
        public string $timezone,
        public string $date,
        public TodayStatus $status,
        public ?CarbonImmutable $pausedSince,
        public int $workedSeconds,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $expectedEndAt,
        public int $leftSeconds,
        public array $bands,
    ) {}
}
