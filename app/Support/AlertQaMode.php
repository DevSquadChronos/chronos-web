<?php

declare(strict_types = 1);

namespace App\Support;

/**
 * The QA mode gate, plus the trigger option lists widened with the short QA windows for faster alert
 * testing. Callers decide which list to use with enabled(): the widened list in QA mode, the normal
 * AlertTriggerOptions list otherwise, so in production the short values are never offered nor accepted.
 */
final class AlertQaMode
{
    public static function enabled(): bool
    {
        return !app()->isProduction();
    }

    /** @return array<int, string> */
    public static function everyHours(): array
    {
        return [...AlertTriggerOptions::EVERY_HOURS_QA, ...AlertTriggerOptions::EVERY_HOURS];
    }

    /** @return array<int, int> */
    public static function thresholds(): array
    {
        return [...AlertTriggerOptions::THRESHOLDS_QA, ...AlertTriggerOptions::THRESHOLDS];
    }

    /** @return array<int, int> */
    public static function idlePercents(): array
    {
        return [...AlertTriggerOptions::IDLE_PERCENTS_QA, ...AlertTriggerOptions::IDLE_PERCENTS];
    }

    /** @return array<int, string> */
    public static function idleAfterHours(): array
    {
        return [...AlertTriggerOptions::IDLE_AFTER_HOURS_QA, ...AlertTriggerOptions::IDLE_AFTER_HOURS];
    }
}
