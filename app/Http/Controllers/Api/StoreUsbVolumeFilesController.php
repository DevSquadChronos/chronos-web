<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreUsbVolumeFilesRequest;
use App\Models\Organization;
use App\Models\UsbVolumeFile;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class StoreUsbVolumeFilesController
{
    public function __invoke(StoreUsbVolumeFilesRequest $request, Organization $organization): JsonResponse
    {
        UsbVolumeFile::query()->insertOrIgnore($request->fileRows());

        return response()->json(
            ['received' => $request->usbDeviceEvent()->files()->count()],
            Response::HTTP_CREATED,
        );
    }
}
