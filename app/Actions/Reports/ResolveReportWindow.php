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
    public function handle(ReportPeriod $period, string $timezone): DashboardWindowDTO
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        [$start, $end] = match ($period) {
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
