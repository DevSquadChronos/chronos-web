<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveTimeboxRequest;
use App\Http\Resources\Api\TimeboxResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;

class UpdateTimeboxController
{
    /**
     * Any edit arms both notifications again against the new settings.
     */
    public function __invoke(SaveTimeboxRequest $request, Organization $organization): JsonResponse
    {
        $timebox = $request->timebox();

        $timebox->update([
            ...$request->validated(),
            'warning_sent_on' => null,
            'limit_sent_on'   => null,
        ]);

        return response()->json(['timebox' => TimeboxResource::make($timebox)]);
    }
}
