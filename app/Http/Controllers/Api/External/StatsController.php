<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Http\Requests\Api\External\StatsRequest;
use App\Http\Resources\Api\External\StatsResource;

class StatsController
{
    public function __invoke(StatsRequest $request, MeasureTrackedTime $measureTrackedTime): StatsResource
    {
        $memberId = $request->memberId();

        $window = new DashboardWindowDTO(
            period: DashboardPeriod::Range,
            timezone: 'UTC',
            startDate: $request->from()->toDateString(),
            endDate: $request->to()->toDateString(),
            from: $request->from(),
            to: $request->to(),
        );

        $measured = $measureTrackedTime->perPerson([$memberId], $window, includeRunning: false, withManual: false)[$memberId];

        return new StatsResource([
            'userId'         => $memberId,
            'trackedSeconds' => $measured['trackedSeconds'],
            'idleSeconds'    => $measured['idleSeconds'],
        ]);
    }
}
