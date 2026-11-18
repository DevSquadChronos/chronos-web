<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

readonly class MeetingTimeRowDTO
{
    public function __construct(
        public int     $userId,
        public string  $name,
        public ?string $avatar,
        public int     $meetingSeconds,
        public int     $trackedSeconds,
        public ?int    $sharePercent,
    ) {}
}
