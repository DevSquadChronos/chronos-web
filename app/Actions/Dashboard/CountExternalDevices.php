<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\UsbDeviceAction;
use App\Models\UsbDeviceEvent;

class CountExternalDevices
{
    /** @return array{externalDevices: array{count: int}} */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $format = new UsbDeviceEvent()->getDateFormat();

        return [
            'externalDevices' => [
                'count' => UsbDeviceEvent::query()
                    ->whereIn('user_id', $query->userIds)
                    ->where('action', UsbDeviceAction::Connected)
                    ->where('occurred_at', '>=', $query->window->from->format($format))
                    ->where('occurred_at', '<', $query->window->to->format($format))
                    ->count(),
            ],
        ];
    }
}
