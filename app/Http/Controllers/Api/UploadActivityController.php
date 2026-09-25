<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\UploadActivity;
use App\Http\Requests\Api\UploadActivityRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class UploadActivityController
{
    public function __invoke(
        UploadActivityRequest $request,
        Organization $organization,
        UploadActivity $uploadActivity,
    ): Response {
        $existed = $organization->run(fn(): bool => $uploadActivity->handle(
            $request->trackingSession(),
            $request->activityPercent(),
            $request->capturedAt(),
        ));

        return response()->noContent($existed ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
