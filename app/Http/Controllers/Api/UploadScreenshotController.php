<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Actions\Tracking\UploadScreenshot;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\UploadScreenshotRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class UploadScreenshotController
{
    public function __invoke(
        UploadScreenshotRequest $request,
        Organization $organization,
        UploadScreenshot $uploadScreenshot,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): Response {
        $user  = $request->user();
        $image = $uploadScreenshot->handle($organization, $user, $request->file('image'), $request->clientId());

        $acceptTrackingSubmission->handle(
            $user,
            TrackingSubmissionType::Screenshot,
            $request->clientSessionId(),
            [
                'client_id'     => $request->clientId(),
                'captured_at'   => $request->capturedAt()->toIso8601String(),
                'display_index' => $request->displayIndex(),
                'disk'          => $image['disk'],
                'path'          => $image['path'],
            ],
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
