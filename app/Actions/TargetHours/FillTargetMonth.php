<?php

declare(strict_types = 1);

namespace App\Actions\TargetHours;

use App\Enums\TargetHourMode;
use App\Models\MonthlyHourTarget;
use Carbon\CarbonImmutable;

/**
 * Copies a validated month form onto the target: a per-workday target keeps its minutes,
 * a month total is entered in hours and stored in minutes.
 */
class FillTargetMonth
{
    /** @param array<string, mixed> $data */
    public function handle(MonthlyHourTarget $target, array $data): void
    {
        $target->mode           = TargetHourMode::from($data['mode']);
        $target->target_minutes = $target->mode === TargetHourMode::PerWorkday
            ? (int) $data['per_workday_minutes']
            : (int) $data['month_total_hours'] * CarbonImmutable::MINUTES_PER_HOUR;
        $target->note = $data['note'] ?? null;
    }
}
