<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Enums\UserDashboardPeriod;
use Carbon\CarbonImmutable;

class UserDashboardWindowDTO
{
    public function __construct(
        public readonly UserDashboardPeriod $period,
        public readonly string $timezone,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function forDates(UserDashboardPeriod $period, string $startDate, string $endDate, string $timezone): self
    {
        return new self(
            period: $period,
            timezone: $timezone,
            startDate: $startDate,
            endDate: $endDate,
            from: CarbonImmutable::createFromFormat('Y-m-d H:i:s', $startDate . ' 00:00:00', $timezone)->utc(),
            to: CarbonImmutable::createFromFormat('Y-m-d H:i:s', $endDate . ' 00:00:00', $timezone)->addDay()->utc(),
        );
    }

    /** @return list<string> */
    public function days(): array
    {
        $first = CarbonImmutable::parse($this->startDate);
        $days  = [];

        for ($day = CarbonImmutable::parse($this->endDate); $day->gte($first); $day = $day->subDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }

    public function isSingleDay(): bool
    {
        return $this->startDate === $this->endDate;
    }
}
