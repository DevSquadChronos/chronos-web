<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Support\AlertQaMode;
use App\Support\AlertTriggerOptions;

/**
 * The trigger values an alert request accepts: the lists widened with the short QA windows in QA mode,
 * the normal AlertTriggerOptions lists otherwise.
 */
trait ValidatesAlertTriggerOptions
{
    /** @return array<int, string> */
    protected function allowedEveryHours(): array
    {
        return AlertQaMode::enabled() ? AlertQaMode::everyHours() : AlertTriggerOptions::EVERY_HOURS;
    }

    /** @return array<int, int> */
    protected function allowedThresholds(): array
    {
        return AlertQaMode::enabled() ? AlertQaMode::thresholds() : AlertTriggerOptions::THRESHOLDS;
    }

    /** @return array<int, int> */
    protected function allowedIdlePercents(): array
    {
        return AlertQaMode::enabled() ? AlertQaMode::idlePercents() : AlertTriggerOptions::IDLE_PERCENTS;
    }

    /** @return array<int, string> */
    protected function allowedIdleAfterHours(): array
    {
        return AlertQaMode::enabled() ? AlertQaMode::idleAfterHours() : AlertTriggerOptions::IDLE_AFTER_HOURS;
    }
}
