<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\UsbDeviceAction;
use App\Models\Organization;
use App\Models\UsbDeviceEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUsbDeviceEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('store', [UsbDeviceEvent::class, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $connectedOnly = 'prohibited_unless:action,' . UsbDeviceAction::Connected->value;

        return [
            'client_event_id'         => ['required', 'uuid'],
            'action'                  => ['required', Rule::enum(UsbDeviceAction::class)],
            'device_identifier'       => ['required', 'string', 'max:255'],
            'volume_name'             => ['nullable', 'string', 'max:255'],
            'volume_uuid'             => ['nullable', 'string', 'max:255'],
            'vendor'                  => ['nullable', 'string', 'max:255'],
            'model'                   => ['nullable', 'string', 'max:255'],
            'vendor_id'               => ['nullable', 'integer', 'between:0,65535'],
            'product_id'              => ['nullable', 'integer', 'between:0,65535'],
            'capacity_bytes'          => ['nullable', 'integer', 'min:0'],
            'filesystem'              => ['nullable', 'string', 'max:50'],
            'file_snapshot_total'     => ['nullable', 'integer', 'between:0,' . UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES, $connectedOnly],
            'file_snapshot_truncated' => ['nullable', 'boolean', $connectedOnly],
            'occurred_at'             => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'computer_name'           => ['nullable', 'string', 'max:255'],
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function clientEventId(): string
    {
        return $this->string('client_event_id')->toString();
    }

    public function computerName(): ?string
    {
        $computerName = $this->validated('computer_name');

        return is_string($computerName) && $computerName !== '' ? $computerName : null;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->date('occurred_at', 'Y-m-d\TH:i:sP')->toImmutable()->utc();
    }

    /**
     * @return array{action: UsbDeviceAction, device_identifier: string, volume_name: ?string, volume_uuid: ?string, vendor: ?string, model: ?string, vendor_id: ?int, product_id: ?int, capacity_bytes: ?int, filesystem: ?string, file_snapshot_total: ?int, file_snapshot_truncated: bool}
     */
    public function eventAttributes(): array
    {
        return [
            'action'                  => $this->enum('action', UsbDeviceAction::class),
            'device_identifier'       => $this->string('device_identifier')->toString(),
            'volume_name'             => $this->validated('volume_name'),
            'volume_uuid'             => $this->validated('volume_uuid'),
            'vendor'                  => $this->validated('vendor'),
            'model'                   => $this->validated('model'),
            'vendor_id'               => $this->validated('vendor_id'),
            'product_id'              => $this->validated('product_id'),
            'capacity_bytes'          => $this->validated('capacity_bytes'),
            'filesystem'              => $this->validated('filesystem'),
            'file_snapshot_total'     => $this->validated('file_snapshot_total'),
            'file_snapshot_truncated' => $this->boolean('file_snapshot_truncated'),
        ];
    }
}
