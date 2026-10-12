<?php

declare(strict_types = 1);

namespace App\Http\Resources;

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
            'id'                    => $event->id,
            'action'                => $event->action->value,
            'actionLabel'           => $event->action->label(),
            'label'                 => $event->volume_name ?? $event->model ?? __('Unnamed device'),
            'deviceIdentifier'      => $event->device_identifier,
            'vendor'                => $event->vendor,
            'model'                 => $event->model,
            'vendorId'              => $event->vendor_id,
            'productId'             => $event->product_id,
            'capacityBytes'         => $event->capacity_bytes,
            'filesystem'            => $event->filesystem,
            'fileSnapshotTotal'     => $event->file_snapshot_total,
            'fileSnapshotTruncated' => $event->file_snapshot_truncated,
            'filesReceived'         => (int) $event->getAttribute('files_count'),
            'occurredAt'            => $event->occurred_at->utc()->toIso8601String(),
        ];
    }
}
