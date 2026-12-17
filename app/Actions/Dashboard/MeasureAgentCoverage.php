<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Models\Device;

class MeasureAgentCoverage
{
    /** A device that has not reported for this long before the period is treated as retired. */
    public const int RETIREMENT_DAYS = 30;

    /** @return array{agentCoverage: array{reporting: int, total: int}} */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $format = new Device()->getDateFormat();
        $from   = $query->window->from->format($format);

        $counts = Device::query()
            ->ofActiveMembers($query->organization, $query->userIds)
            ->join('device_check_ins', 'device_check_ins.device_id', '=', 'devices.id')
            ->where('device_check_ins.organization_id', $query->organization->id)
            ->where('device_check_ins.seen_at', '>=', $query->window->from->subDays(self::RETIREMENT_DAYS)->format($format))
            ->where('device_check_ins.seen_at', '<', $query->window->to->format($format))
            ->toBase()
            ->selectRaw('COUNT(DISTINCT devices.id) as total')
            ->selectRaw('COUNT(DISTINCT CASE WHEN device_check_ins.seen_at >= ? THEN devices.id END) as reporting', [$from])
            ->first();

        return [
            'agentCoverage' => [
                'reporting' => (int) ($counts->reporting ?? 0),
                'total'     => (int) ($counts->total ?? 0),
            ],
        ];
    }
}
