<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\UpsertTrackingSessionRequest;
use App\Http\Resources\Api\AcceptedTrackingSessionResource;
use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UpsertTrackingSessionController
{
    public function __invoke(
        UpsertTrackingSessionRequest $request,
        Organization $organization,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): JsonResponse {
        $member = $request->user();
        $sync   = $request->toDTO();

        $existing = TrackingSession::query()->forClientSession($sync->clientSessionId)->first();

        if ($existing instanceof TrackingSession) {
            abort_unless($member->can('update', $existing), 404);
        }

        $acceptTrackingSubmission->handle(
            $member,
            TrackingSubmissionType::Session,
            $sync->clientSessionId,
            $request->submittedPayload(),
        );

        return response()->json(
            ['session' => new AcceptedTrackingSessionResource($sync)->resolve($request)],
            Response::HTTP_ACCEPTED,
        );
    }
}
