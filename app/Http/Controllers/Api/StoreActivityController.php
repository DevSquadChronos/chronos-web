<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\StoreActivityRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreActivityController
{
    public function __invoke(
        StoreActivityRequest $request,
        Organization $organization,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): Response {
        $acceptTrackingSubmission->handle(
            $request->user(),
            TrackingSubmissionType::Activity,
            $request->clientSessionId(),
            [
                'mouse_activity_percent'    => $request->mouseActivityPercent(),
                'keyboard_activity_percent' => $request->keyboardActivityPercent(),
                'keystrokes'                => $request->keystrokes(),
                'mouse_movements'           => $request->mouseMovements(),
                'meeting_app'               => $request->meetingApp()?->value,
                'captured_at'               => $request->capturedAt()->toIso8601String(),
            ],
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
