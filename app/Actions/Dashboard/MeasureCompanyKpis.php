<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\OrganizationUser;
use App\Support\MetricChange;

class MeasureCompanyKpis
{
    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly ResolveWorkingNow $resolveWorkingNow,
    ) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $current  = $this->totals($query->trackedTime(), $query->window);
        $previous = $this->totals($this->measureTrackedTime->perPerson($query->userIds, $query->previous, $query->projectIds), $query->previous);

        $hasPrevious = $previous['tracked'] > 0;

        return [
            'trackedSeconds'         => $current['tracked'],
            'trackedChange'          => MetricChange::percent($current['tracked'], $previous['tracked']),
            'avgPerPersonDaySeconds' => $current['avgPerPersonDay'],
            'avgPerPersonChange'     => MetricChange::difference($current['avgPerPersonDay'] / 60, $previous['avgPerPersonDay'] / 60, $hasPrevious),
            'idlePercent'            => $current['idlePercent'],
            'idleChange'             => MetricChange::difference($current['idlePercent'], $previous['idlePercent'], $hasPrevious),
            'trackingNow'            => count($this->resolveWorkingNow->handle($query->userIds, $query->projectIds)),
            'activeMembers'          => $this->activeMembers($query),
        ];
    }

    /**
     * @param array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int}> $measured
     *
     * @return array{tracked: int, avgPerPersonDay: int, idlePercent: float}
     */
    private function totals(array $measured, DashboardWindowDTO $window): array
    {
        $tracked  = array_sum(array_column($measured, 'trackedSeconds'));
        $idle     = array_sum(array_column($measured, 'idleSeconds'));
        $tracking = count(array_filter($measured, fn(array $person) => $person['trackedSeconds'] > 0));

        return [
            'tracked'         => $tracked,
            'avgPerPersonDay' => $tracking === 0 ? 0 : (int) round($tracked / ($tracking * $window->weekdays())),
            'idlePercent'     => $tracked === 0 ? 0.0 : round($idle / $tracked * 100, 1),
        ];
    }

    private function activeMembers(CompanyDashboardQueryDTO $query): int
    {
        return OrganizationUser::query()
            ->where('organization_id', $query->organization->id)
            ->whereIn('user_id', $query->userIds)
            ->active()
            ->count();
    }
}
