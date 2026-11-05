<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

class MeetingTimeRowDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly ?string $avatar,
        public readonly int $meetingSeconds,
        public readonly int $trackedSeconds,
        public readonly ?int $sharePercent,
    ) {}
}
