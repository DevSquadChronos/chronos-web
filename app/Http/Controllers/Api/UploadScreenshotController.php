<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\UploadScreenshot;
use App\Http\Requests\Api\UploadScreenshotRequest;
use App\Http\Resources\Api\MonitoringSettingsResource;
use App\Http\Resources\Api\ScreenshotResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UploadScreenshotController
{
    public function __invoke(
        UploadScreenshotRequest $request,
        Organization $organization,
        UploadScreenshot $uploadScreenshot,
    ): Response {
        $user = $request->user();
        $role = $user->organizationRole($organization);

        $result = $organization->run(fn(): ?array => $uploadScreenshot->handle(
            $organization,
            $request->trackingSession(),
            $user,
            $role,
            $request->file('image'),
            $request->capturedAt(),
            $request->displayIndex(),
            $request->activityPercent(),
            $request->clientId(),
        ));

        if ($result === null) {
            return response()->noContent();
        }

        [$screenshot, $existed, $settings] = $result;

        return $organization->run(fn(): JsonResponse => response()->json(
            [
                'screenshot'         => new ScreenshotResource($screenshot),
                'monitoringSettings' => new MonitoringSettingsResource($settings),
            ],
            $existed ? Response::HTTP_OK : Response::HTTP_CREATED,
        ));
    }
}
