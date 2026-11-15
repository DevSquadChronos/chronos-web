<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Enums\DashboardPeriod;
use Carbon\CarbonImmutable;

class DashboardWindowDTO
{
    public function __construct(
        public readonly DashboardPeriod $period,
        public readonly string $timezone,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function forDates(DashboardPeriod $period, string $startDate, string $endDate, string $timezone): self
    {
        return new self(
            period: $period,
            timezone: $timezone,
            startDate: $startDate,
            endDate: $endDate,
            from: self::startOfLocalDay($startDate, $timezone),
            to: self::startOfLocalDay(CarbonImmutable::parse($endDate)->addDay()->toDateString(), $timezone),
        );
    }

    /**
     * The UTC instant a local calendar day starts. Where daylight saving skips
     * midnight the day starts at the first local time that exists, so a day
     * always ends exactly where the next one starts.
     */
    public static function startOfLocalDay(string $date, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone)->startOfDay()->utc();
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

    /** @return array<int, array{date: string, from: CarbonImmutable, to: CarbonImmutable}> */
    public function endedWorkdays(): array
    {
        $today    = CarbonImmutable::now($this->timezone)->toDateString();
        $workdays = [];

        foreach (array_reverse($this->days()) as $date) {
            $day = CarbonImmutable::parse($date, $this->timezone)->startOfDay();

            if ($date >= $today || $day->isWeekend()) {
                continue;
            }

            $workdays[] = [
                'date' => $date,
                'from' => self::startOfLocalDay($date, $this->timezone),
                'to'   => self::startOfLocalDay($day->addDay()->toDateString(), $this->timezone),
            ];
        }

        return $workdays;
    }

    public function isSingleDay(): bool
    {
        return $this->startDate === $this->endDate;
    }

    /** @return array{startDate: string, endDate: string, isSingleDay: bool} */
    public function toArray(): array
    {
        return [
            'startDate'   => $this->startDate,
            'endDate'     => $this->endDate,
            'isSingleDay' => $this->isSingleDay(),
        ];
    }
}
