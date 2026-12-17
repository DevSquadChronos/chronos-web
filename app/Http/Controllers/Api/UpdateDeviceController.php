<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Devices\RecordDeviceCheckIn;
use App\Http\Requests\Api\UpdateDeviceRequest;
use App\Models\Organization;
use Illuminate\Http\Response;

class UpdateDeviceController
{
    public function __invoke(UpdateDeviceRequest $request, Organization $organization, RecordDeviceCheckIn $recordDeviceCheckIn): Response
    {
        $recordDeviceCheckIn->handle($request->user(), $request->deviceAttributes());

        return response()->noContent();
    }
}
