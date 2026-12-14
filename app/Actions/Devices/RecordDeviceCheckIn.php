<?php

declare(strict_types = 1);

namespace App\Actions\Devices;

use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\User;

class RecordDeviceCheckIn
{
    /**
     * Registers the member's device on its first check-in, keeps its details
     * current and records the 15-minute slot it reported in.
     *
     * @param  array{identifier: string, computer_name: ?string, app_version: ?string}  $attributes
     */
    public function handle(User $user, array $attributes): Device
    {
        $device = Device::query()->updateOrCreate(
            ['user_id' => $user->id, 'identifier' => $attributes['identifier']],
            ['computer_name' => $attributes['computer_name'], 'app_version' => $attributes['app_version']],
        );

        $checkIn = new DeviceCheckIn();

        DeviceCheckIn::query()->insertOrIgnore([
            'organization_id' => $device->organization_id,
            'device_id'       => $device->id,
            'seen_at'         => DeviceCheckIn::slotFor(now())->format($checkIn->getDateFormat()),
        ]);

        return $device;
    }
}
