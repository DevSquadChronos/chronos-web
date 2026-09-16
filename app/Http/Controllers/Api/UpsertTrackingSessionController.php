<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\UpsertTrackingSession;
use App\Http\Requests\Api\UpsertTrackingSessionRequest;
use App\Http\Resources\Api\TrackingSessionResource;
use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UpsertTrackingSessionController
{
    public function __invoke(
        UpsertTrackingSessionRequest $request,
        Organization $organization,
        UpsertTrackingSession $upsertTrackingSession,
    ): JsonResponse {
        $member = $request->user();
        $sync   = $request->toDTO();

        [$session, $existed] = $organization->run(function () use ($request, $member, $sync, $upsertTrackingSession): array {
            $existing = TrackingSession::query()->forClientSession($sync->clientSessionId)->first();

            if ($existing instanceof TrackingSession) {
                abort_unless($member->can('update', $existing), 404);
            }

            $session = $upsertTrackingSession->handle($member, $sync);

            return [
                new TrackingSessionResource($session)->resolve($request),
                $existing instanceof TrackingSession,
            ];
        });

        return response()->json(
            ['session' => $session],
            $existed ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
