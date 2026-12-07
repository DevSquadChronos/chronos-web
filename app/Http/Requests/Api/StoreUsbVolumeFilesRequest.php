<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\UsbDeviceAction;
use App\Models\Organization;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreUsbVolumeFilesRequest extends FormRequest
{
    public const int MAX_ENTRIES_PER_REQUEST = 500;

    private ?UsbDeviceEvent $usbDeviceEvent = null;

    public function authorize(): bool
    {
        if (!$this->user()->can('store', [UsbDeviceEvent::class, $this->organization()])) {
            return false;
        }

        $this->usbDeviceEvent = UsbDeviceEvent::query()
            ->where('user_id', $this->user()->id)
            ->where('client_event_id', $this->route('clientEventId'))
            ->firstOrFail();

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'files'                => ['required', 'array', 'min:1', 'max:' . self::MAX_ENTRIES_PER_REQUEST],
            'files.*.parent_path'  => ['required', 'string', 'max:4096', 'starts_with:/'],
            'files.*.name'         => ['required', 'string', 'max:255'],
            'files.*.is_directory' => ['required', 'boolean'],
            'files.*.size_bytes'   => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $event = $this->usbDeviceEvent();

            if ($event->action !== UsbDeviceAction::Connected) {
                $validator->errors()->add('files', __('Files can only be attached to a connected event.'));

                return;
            }

            $incomingHashes = array_column($this->fileRows(), 'path_hash');

            $alreadyStored = $event->files()->whereIn('path_hash', $incomingHashes)->count();
            $storedTotal   = $event->files()->count();

            if ($storedTotal + count($incomingHashes) - $alreadyStored > UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES) {
                $validator->errors()->add('files', __('A file snapshot cannot hold more than :max entries.', ['max' => UsbDeviceEvent::MAX_FILE_SNAPSHOT_ENTRIES]));
            }
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function usbDeviceEvent(): UsbDeviceEvent
    {
        return $this->usbDeviceEvent ?? throw new \RuntimeException('USB device event not resolved yet.');
    }

    /**
     * @return array<int, array{usb_device_event_id: int, parent_path: string, name: string, is_directory: bool, size_bytes: ?int, path_hash: string}>
     */
    public function fileRows(): array
    {
        /** @var array<int, array{parent_path: string, name: string, is_directory: bool|int|string, size_bytes?: ?int}> $files */
        $files = $this->input('files', []);

        return collect($files)
            ->map(fn(array $file) => [
                'usb_device_event_id' => $this->usbDeviceEvent()->id,
                'parent_path'         => $file['parent_path'],
                'name'                => $file['name'],
                'is_directory'        => filter_var($file['is_directory'], FILTER_VALIDATE_BOOLEAN),
                'size_bytes'          => $file['size_bytes'] ?? null,
                'path_hash'           => UsbVolumeFile::pathHash($file['parent_path'], $file['name']),
            ])
            ->unique('path_hash')
            ->values()
            ->all();
    }
}
