<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\OrganizationUser;
use App\Support\MetricChange;
use Carbon\CarbonImmutable;

class MeasureCompanyKpis
{
    private const int MONTH_DAYS = 30;

    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly ResolveWorkingNow $resolveWorkingNow,
    ) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $current  = $this->totals($query->trackedTime(), $query->window);
        $previous = $this->totals($this->measureTrackedTime->perPerson($query->userIds, $query->previous, $query->projectIds, withManual: false), $query->previous);

        $hasPrevious = $previous['tracked'] > 0;

        return [
            'trackedSeconds'           => $current['tracked'],
            'trackedChange'            => MetricChange::percent($current['tracked'], $previous['tracked']),
            'avgPerPersonDaySeconds'   => $current['avgPerPersonDay'],
            'avgPerPersonMonthSeconds' => $this->avgPerPersonMonth($query),
            'avgPerPersonChange'       => MetricChange::difference($current['avgPerPersonDay'] / 60, $previous['avgPerPersonDay'] / 60, $hasPrevious),
            'idlePercent'              => $current['idlePercent'],
            'idleChange'               => MetricChange::difference($current['idlePercent'], $previous['idlePercent'], $hasPrevious),
            'trackingNow'              => count($this->resolveWorkingNow->handle($query->userIds, $query->projectIds)),
            'activeMembers'            => $this->activeMembers($query),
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
        $tracking = $this->trackingCount($measured);

        return [
            'tracked'         => $tracked,
            'avgPerPersonDay' => $tracking === 0 ? 0 : (int) round($tracked / ($tracking * $window->weekdays())),
            'idlePercent'     => $tracked === 0 ? 0.0 : round($idle / $tracked * 100, 1),
        ];
    }

    /**
     * Average tracked time per person over the last 30 days. Fixed to that window, like
     * "tracking now", so it ignores the selected period (still honoring the people filter).
     */
    private function avgPerPersonMonth(CompanyDashboardQueryDTO $query): int
    {
        $timezone = $query->window->timezone;
        $today    = CarbonImmutable::now($timezone)->startOfDay();
        $window   = DashboardWindowDTO::forDates(
            DashboardPeriod::Past30Days,
            $today->subDays(self::MONTH_DAYS - 1)->toDateString(),
            $today->toDateString(),
            $timezone,
        );

        $measured = $this->measureTrackedTime->perPerson($query->userIds, $window, $query->projectIds, withActivity: false, withManual: false);
        $tracking = $this->trackingCount($measured);

        return $tracking === 0 ? 0 : (int) round(array_sum(array_column($measured, 'trackedSeconds')) / $tracking);
    }

    /**
     * @param array<int, array{trackedSeconds: int}> $measured
     */
    private function trackingCount(array $measured): int
    {
        return count(array_filter($measured, fn(array $person) => $person['trackedSeconds'] > 0));
    }

    private function activeMembers(CompanyDashboardQueryDTO $query): int
    {
        if ($query->userIds === []) {
            return 0;
        }

        return OrganizationUser::query()
            ->where('organization_id', $query->organization->id)
            ->whereIn('user_id', $query->userIds)
            ->active()
            ->count();
    }
}
