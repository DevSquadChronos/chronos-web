<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\StoreActivity;
use App\Http\Requests\Api\StoreActivityRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreActivityController
{
    public function __invoke(
        StoreActivityRequest $request,
        Organization $organization,
        StoreActivity $storeActivity,
    ): Response {
        $existed = $organization->run(fn(): bool => $storeActivity->handle(
            $request->trackingSession(),
            $request->activityPercent(),
            $request->capturedAt(),
        ));

        return response()->noContent($existed ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
