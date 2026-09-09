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
    ): JsonResponse {
        $user   = $request->user();
        $period = $request->period();
        $role   = $user->organizationRole($organization);

        [$screenshot, $existed, $settings] = $organization->run(function () use ($request, $organization, $period, $user, $role, $uploadScreenshot): array {
            [$screenshot, $existed, $settings] = $uploadScreenshot->handle(
                $organization,
                $period,
                $user,
                $role,
                $request->file('image'),
                $request->capturedAt(),
                $request->displayIndex(),
            );

            return [new ScreenshotResource($screenshot)->resolve($request), $existed, $settings];
        });

        return response()->json(
            [
                'screenshot'         => $screenshot,
                'monitoringSettings' => new MonitoringSettingsResource($settings),
            ],
            $existed ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
