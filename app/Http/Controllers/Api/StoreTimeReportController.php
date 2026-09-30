<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\RecordTrackingSessionTimeDelta;
use App\Http\Requests\Api\StoreTimeReportRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreTimeReportController
{
    public function __invoke(
        StoreTimeReportRequest $request,
        Organization $organization,
        RecordTrackingSessionTimeDelta $recordTimeDelta,
    ): Response {
        $organization->run(fn() => $recordTimeDelta->handle($request->trackingSession(), $request->elapsedMilliseconds()));

        return response()->noContent(Response::HTTP_CREATED);
    }
}
