<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Http\Requests\Api\TimeSummaryRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class TimeSummaryController
{
    /** @var array<int, string> */
    private const array ACTIVITY_KEYS = ['today', 'week', 'month'];

    public function __invoke(TimeSummaryRequest $request, Organization $organization, MeasureTrackedTime $measureTrackedTime): JsonResponse
    {
        $userId       = $request->user()->id;
        $timezone     = $organization->resolvedTimezone();
        $withActivity = $request->boolean('with_activity');

        $summary  = [];
        $activity = [];

        foreach ($request->windows() as $window) {
            $summary[$window['key']] = (int) TimeEntry::query()
                ->where('user_id', $userId)
                ->where('started_at', '>=', $window['from'])
                ->where('started_at', '<', $window['to'])
                ->sum('tracked_seconds');

            if (!$withActivity || !in_array($window['key'], self::ACTIVITY_KEYS, true)) {
                continue;
            }

            $measured = $measureTrackedTime->perPerson([$userId], $this->dashboardWindow($window['from'], $window['to'], $timezone))[$userId];

            $activity[$window['key']] = [
                'tracked_seconds' => $measured['trackedSeconds'],
                'idle_seconds'    => $measured['idleSeconds'],
                'manual_seconds'  => $measured['manualSeconds'],
            ];
        }

        if (!$withActivity) {
            return response()->json(['summary' => $summary]);
        }

        return response()->json(['summary' => $summary, 'activity' => (object) $activity]);
    }

    private function dashboardWindow(CarbonImmutable $from, CarbonImmutable $to, string $timezone): DashboardWindowDTO
    {
        return new DashboardWindowDTO(
            period: DashboardPeriod::Range,
            timezone: $timezone,
            startDate: $from->setTimezone($timezone)->toDateString(),
            endDate: $to->subSecond()->setTimezone($timezone)->toDateString(),
            from: $from->utc(),
            to: $to->utc(),
        );
    }
}
