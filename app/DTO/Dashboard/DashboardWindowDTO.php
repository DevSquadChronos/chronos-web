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

    /** @return list<array{date: string, isWeekend: bool, from: CarbonImmutable, to: CarbonImmutable}> */
    public function daySpans(): array
    {
        return array_map(function (string $date) {
            $day = CarbonImmutable::parse($date, $this->timezone)->startOfDay();

            return ['date' => $date, 'isWeekend' => $day->isWeekend(), 'from' => $day->utc(), 'to' => $day->addDay()->utc()];
        }, array_reverse($this->days()));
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

    /**
     * @param array<int, array{date: string, from: CarbonImmutable, to: CarbonImmutable}> $spans
     * @param literal-string $column
     * @return array{literal-string, list<string>}
     */
    public static function dayCase(array $spans, string $column, string $format): array
    {
        $bindings = [];

        foreach ($spans as $span) {
            $bindings[] = $span['from']->format($format);
            $bindings[] = $span['to']->format($format);
            $bindings[] = $span['date'];
        }

        return ['CASE' . str_repeat(" WHEN {$column} >= ? AND {$column} < ? THEN ?", count($spans)) . ' END', $bindings];
    }

    /**
     * @param array<int, array{date: string, from: CarbonImmutable, to: CarbonImmutable}> $spans
     * @param literal-string $column
     * @return array{literal-string, list<int|string>}
     */
    public static function dayOf(array $spans, string $column, string $format): array
    {
        $offsets = array_unique(array_map(
            fn(array $span) => $span['to']->getTimestamp() - $span['from']->getTimestamp() === 86_400
                ? CarbonImmutable::parse($span['date'], 'UTC')->getTimestamp() - $span['from']->getTimestamp()
                : null,
            $spans,
        ), SORT_REGULAR);

        if (count($offsets) !== 1 || $offsets[array_key_first($offsets)] === null) {
            return self::dayCase($spans, $column, $format);
        }

        return ["DATE(DATE_ADD({$column}, INTERVAL ? SECOND))", [(int) $offsets[array_key_first($offsets)]]];
    }

    public function previous(): self
    {
        $start = CarbonImmutable::parse($this->startDate);
        $end   = CarbonImmutable::parse($this->endDate);

        [$previousStart, $previousEnd] = match ($this->period) {
            DashboardPeriod::ThisWeek  => [$start->subWeek(), $end->subWeek()],
            DashboardPeriod::ThisMonth => [$start->subMonthNoOverflow(), $end->subMonthNoOverflow()],
            default                    => [$start->subDays(count($this->days())), $start->subDay()],
        };

        return self::forDates(DashboardPeriod::Range, $previousStart->toDateString(), $previousEnd->toDateString(), $this->timezone);
    }

    public function endedSoFar(): ?self
    {
        $yesterday = CarbonImmutable::now($this->timezone)->subDay()->toDateString();

        if ($this->startDate > $yesterday) {
            return null;
        }

        return self::forDates($this->period, $this->startDate, min($this->endDate, $yesterday), $this->timezone);
    }

    public function weekdays(): int
    {
        $weekdays = count(array_filter($this->days(), fn(string $date) => !CarbonImmutable::parse($date)->isWeekend()));

        return max(1, $weekdays);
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
