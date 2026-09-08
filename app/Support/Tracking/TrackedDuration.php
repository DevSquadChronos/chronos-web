<?php

declare(strict_types = 1);

namespace App\Support\Tracking;

use Carbon\CarbonImmutable;

class TrackedDuration
{
    /** @var array<int, int> */
    private array $cumulativeMilliseconds;

    /** @param array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}> $periods */
    public function __construct(array $periods)
    {
        $cumulative = 0;
        $totals     = [];

        foreach (array_values($periods) as $index => $period) {
            $cumulative += self::millisecondsBetween($period['started_at'], $period['ended_at']);

            $totals[$index] = $cumulative;
        }

        $this->cumulativeMilliseconds = $totals;
    }

    public static function millisecondsBetween(CarbonImmutable $startedAt, ?CarbonImmutable $endedAt): int
    {
        if (!$endedAt instanceof CarbonImmutable) {
            return 0;
        }

        return (int) round($startedAt->diffInMilliseconds($endedAt));
    }

    public static function secondsFromMilliseconds(int $milliseconds): int
    {
        return (int) round($milliseconds / 1000);
    }

    public function totalSeconds(): int
    {
        return self::secondsFromMilliseconds($this->millisecondsThrough(count($this->cumulativeMilliseconds) - 1));
    }

    public function secondsForPeriod(int $index): int
    {
        return self::secondsFromMilliseconds($this->millisecondsThrough($index))
            - self::secondsFromMilliseconds($this->millisecondsThrough($index - 1));
    }

    private function millisecondsThrough(int $index): int
    {
        return $this->cumulativeMilliseconds[$index] ?? 0;
    }
}
