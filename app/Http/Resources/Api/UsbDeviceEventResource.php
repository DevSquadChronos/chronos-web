<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\UsbDeviceEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UsbDeviceEvent
 */
class UsbDeviceEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var UsbDeviceEvent $event */
        $event = $this->resource;

        return [
            'clientEventId' => $event->client_event_id,
            'action'        => $event->action->value,
            'occurredAt'    => $event->occurred_at->utc()->toIso8601String(),
        ];
    }
}
