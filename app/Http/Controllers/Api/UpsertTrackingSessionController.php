<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\UpsertTrackingSessionRequest;
use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class UpsertTrackingSessionController
{
    use AuthorizesRequests;

    public function __invoke(
        UpsertTrackingSessionRequest $request,
        Organization $organization,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): Response {
        $member          = $request->user();
        $clientSessionId = $request->validated('client_session_id');

        $existing = TrackingSession::query()->forClientSession($clientSessionId)->first();

        if ($existing instanceof TrackingSession) {
            $this->authorize('update', $existing);
        }

        if ($request->tracksAfterArchive()) {
            $payloadBeforeArchive = $request->payloadBeforeArchive();

            if (!is_null($payloadBeforeArchive)) {
                $acceptTrackingSubmission->handle(
                    $member,
                    TrackingSubmissionType::Session,
                    $clientSessionId,
                    $payloadBeforeArchive,
                );
            }

            throw ValidationException::withMessages([
                'project' => __('This project was archived. Time can no longer be tracked on it.'),
            ]);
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
