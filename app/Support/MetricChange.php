<?php

declare(strict_types = 1);

namespace App\Support;

final class MetricChange
{
    /**
     * Relative change in percent; null when there is nothing to compare with.
     *
     * @return array{value: float, direction: string}|null
     */
    public static function percent(float $current, float $previous): ?array
    {
        if ($previous <= 0) {
            return null;
        }

        return self::shape(round(($current - $previous) / $previous * 100, 1));
    }

    /**
     * Absolute difference, e.g. percentage points or minutes.
     *
     * @return array{value: float, direction: string}|null
     */
    public static function difference(?float $current, ?float $previous, bool $hasPrevious = true): ?array
    {
        if ($current === null || $previous === null || !$hasPrevious) {
            return null;
        }

        return self::shape(round($current - $previous, 1));
    }

    /** @return array{value: float, direction: string} */
    private static function shape(float $delta): array
    {
        return [
            'value'     => abs($delta),
            'direction' => match (true) {
                $delta > 0 => 'up',
                $delta < 0 => 'down',
                default    => 'flat',
            },
        ];
    }
}
