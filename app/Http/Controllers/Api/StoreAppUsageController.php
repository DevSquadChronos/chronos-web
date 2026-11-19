<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\StoreAppUsageRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreAppUsageController
{
    public function __invoke(
        StoreAppUsageRequest $request,
        Organization $organization,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): Response {
        $acceptTrackingSubmission->handle(
            $request->user(),
            TrackingSubmissionType::AppUsage,
            $request->clientSessionId(),
            [
                'captured_at' => $request->capturedAt()->toIso8601String(),
                'entries'     => $request->entries(),
            ],
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
