<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Enums\ReportPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class ResolveReportWindow
{
    /** @param ?array{0: string, 1: string} $customRange */
    public function handle(ReportPeriod $period, string $timezone, ?array $customRange = null): DashboardWindowDTO
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        [$start, $end] = $customRange !== null ? [CarbonImmutable::parse($customRange[0], $timezone), CarbonImmutable::parse($customRange[1], $timezone)] : match ($period) {
            ReportPeriod::Yesterday => [$today->subDay(), $today->subDay()],
            ReportPeriod::ThisWeek  => [$today->startOfWeek(CarbonInterface::MONDAY), $today],
            ReportPeriod::LastWeek  => [
                $today->startOfWeek(CarbonInterface::MONDAY)->subWeek(),
                $today->startOfWeek(CarbonInterface::MONDAY)->subDay(),
            ],
            ReportPeriod::ThisMonth => [$today->startOfMonth(), $today],
        };

        return DashboardWindowDTO::forDates(
            DashboardPeriod::Range,
            $start->toDateString(),
            $end->min($today)->toDateString(),
            $timezone,
        );
    }
}
