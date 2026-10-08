<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\UpsertTrackingSessionRequest;
use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class UpsertTrackingSessionController
{
    public function __invoke(
        UpsertTrackingSessionRequest $request,
        Organization $organization,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): Response {
        $member          = $request->user();
        $clientSessionId = $request->validated('client_session_id');

        $existing = TrackingSession::query()->forClientSession($clientSessionId)->first();

        if ($existing instanceof TrackingSession) {
            Gate::forUser($member)->authorize('update', $existing);
        }

        $acceptTrackingSubmission->handle(
            $member,
            TrackingSubmissionType::Session,
            $clientSessionId,
            $request->submittedPayload(),
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
