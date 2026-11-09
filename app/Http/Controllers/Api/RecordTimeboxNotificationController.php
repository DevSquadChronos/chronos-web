<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\RecordTimeboxNotificationRequest;
use App\Http\Resources\Api\TimeboxResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;

class RecordTimeboxNotificationController
{
    /**
     * The app reports a notification it showed. Reporting it again in the same
     * period keeps the first record.
     */
    public function __invoke(RecordTimeboxNotificationRequest $request, Organization $organization): JsonResponse
    {
        $kind    = $request->kind();
        $timebox = $request->timebox();
        $today   = $request->today();

        if (!$timebox->wasSent($kind, $today)) {
            $timebox->update([$kind->sentColumn() => $today]);
        }

        return response()->json(['timebox' => TimeboxResource::make($timebox)]);
    }
}
