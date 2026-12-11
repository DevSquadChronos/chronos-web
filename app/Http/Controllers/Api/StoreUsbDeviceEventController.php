<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Enums\SuspiciousActivityPattern;
use App\Enums\UsbDeviceAction;
use App\Http\Requests\Api\StoreUsbDeviceEventRequest;
use App\Http\Resources\Api\UsbDeviceEventResource;
use App\Jobs\RecordSuspiciousActivity;
use App\Models\Organization;
use App\Models\UsbDeviceEvent;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class StoreUsbDeviceEventController
{
    public function __invoke(StoreUsbDeviceEventRequest $request, Organization $organization): JsonResponse
    {
        $event = UsbDeviceEvent::query()->createOrFirst(
            ['user_id' => $request->user()->id, 'client_event_id' => $request->clientEventId()],
            [...$request->eventAttributes(), 'occurred_at' => $request->occurredAt()],
        );

        if ($event->action === UsbDeviceAction::Connected) {
            RecordSuspiciousActivity::dispatch(
                $event->user_id,
                SuspiciousActivityPattern::ExternalDevice,
                $event->client_event_id,
                $event->occurred_at,
                subject: $event->volume_name ?? $event->model ?? $event->vendor ?? $event->device_identifier,
                computerName: $request->computerName(),
            );
        }

        return response()->json(
            ['event' => new UsbDeviceEventResource($event)->resolve($request)],
            $event->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }
}
