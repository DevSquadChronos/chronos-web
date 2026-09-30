<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\UpdateTimeReportRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class UpdateTimeReportController
{
    public function __invoke(UpdateTimeReportRequest $request, Organization $organization): Response
    {
        $organization->run(fn() => $request->trackingSession()->increment('unsynced_elapsed_ms', $request->elapsedMilliseconds()));

        return response()->noContent(Response::HTTP_OK);
    }
}
