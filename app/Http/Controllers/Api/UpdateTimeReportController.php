<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\AcceptTrackingSubmission;
use App\Enums\TrackingSubmissionType;
use App\Http\Requests\Api\UpdateTimeReportRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class UpdateTimeReportController
{
    public function __invoke(
        UpdateTimeReportRequest $request,
        Organization $organization,
        AcceptTrackingSubmission $acceptTrackingSubmission,
    ): Response {
        $acceptTrackingSubmission->handle(
            $request->user(),
            TrackingSubmissionType::TimeReport,
            $request->clientSessionId(),
            [
                'elapsed_ms'  => $request->elapsedMilliseconds(),
                'captured_at' => $request->date('captured_at', 'Y-m-d\TH:i:sP')->toIso8601String(),
            ],
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
