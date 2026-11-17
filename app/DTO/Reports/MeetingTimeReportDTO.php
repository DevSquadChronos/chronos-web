<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

class MeetingTimeReportDTO
{
    /** @param list<MeetingTimeRowDTO> $rows */
    public function __construct(
        public readonly array $rows,
        public readonly int $totalMeetingSeconds,
        public readonly int $totalTrackedSeconds,
        public readonly ?int $totalSharePercent,
    ) {}
}
