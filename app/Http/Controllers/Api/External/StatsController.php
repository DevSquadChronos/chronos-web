<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Http\Requests\Api\External\StatsRequest;
use App\Http\Resources\Api\External\StatsResource;
use App\Models\Organization;

class StatsController
{
    public function __invoke(StatsRequest $request, MeasureTrackedTime $measureTrackedTime): StatsResource
    {
        $memberId = $request->memberId();

        $timezone = Organization::currentTimezone();

        $window = new DashboardWindowDTO(
            period: DashboardPeriod::Range,
            timezone: $timezone,
            startDate: $request->from()->setTimezone($timezone)->toDateString(),
            endDate: $request->to()->setTimezone($timezone)->toDateString(),
            from: $request->from(),
            to: $request->to(),
        );

        $measured = $measureTrackedTime->perPerson([$memberId], $window, includeRunning: false)[$memberId];

        return new StatsResource([
            'userId'         => $memberId,
            'trackedSeconds' => $measured['trackedSeconds'],
            'idleSeconds'    => $measured['idleSeconds'],
        ]);
    }
}
