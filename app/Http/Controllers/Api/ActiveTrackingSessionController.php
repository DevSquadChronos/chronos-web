<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\TrackingSessionResource;
use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActiveTrackingSessionController
{
    use AuthorizesRequests;

    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        $session = $organization->run(function () use ($request): ?array {
            $session = TrackingSession::query()->activeFor($request->user()->id)->first();

            return $session instanceof TrackingSession
                ? new TrackingSessionResource($session)->resolve($request)
                : null;
        });

        return response()->json(['session' => $session]);
    }
}
