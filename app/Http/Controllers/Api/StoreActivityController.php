<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreActivityRequest;
use App\Models\Activity;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreActivityController
{
    public function __invoke(StoreActivityRequest $request, Organization $organization): Response
    {
        $organization->run(fn(): Activity => Activity::query()->create([
            'tracking_session_id'       => $request->trackingSession()->id,
            'mouse_activity_percent'    => $request->mouseActivityPercent(),
            'keyboard_activity_percent' => $request->keyboardActivityPercent(),
            'captured_at'               => $request->capturedAt(),
        ]));

        return response()->noContent(Response::HTTP_CREATED);
    }
}
