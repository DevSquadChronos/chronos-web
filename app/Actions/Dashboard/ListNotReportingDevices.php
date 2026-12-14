<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Models\Device;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ListNotReportingDevices
{
    /**
     * The devices counted by agent coverage that did not report in the period, the one silent the longest first.
     *
     * @return array{devices: list<array{id: int, userName: string, avatarUrl: string|null, computerName: string|null, lastSeenAt: string}>}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $format = new Device()->getDateFormat();

        $silentDevices = Device::query()
            ->ofActiveMembers($query->organization, $query->userIds)
            ->join('device_check_ins', 'device_check_ins.device_id', '=', 'devices.id')
            ->where('device_check_ins.organization_id', $query->organization->id)
            ->where('device_check_ins.seen_at', '>=', $query->window->from->subDays(MeasureAgentCoverage::RETIREMENT_DAYS)->format($format))
            ->where('device_check_ins.seen_at', '<', $query->window->to->format($format))
            ->groupBy('devices.id')
            ->havingRaw('MAX(device_check_ins.seen_at) < ?', [$query->window->from->format($format)])
            ->toBase()
            ->select(['devices.id', 'devices.user_id', 'devices.computer_name'])
            ->selectRaw('MAX(device_check_ins.seen_at) as last_seen_at')
            ->get();

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey($silentDevices->pluck('user_id')->unique()->all())
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $rows = [];

        foreach ($silentDevices as $device) {
            $user = $users->get((int) $device->user_id);

            if ($user === null) {
                continue;
            }

            $rows[] = [
                'id'           => (int) $device->id,
                'userName'     => $user->name,
                'avatarUrl'    => $user->avatar,
                'computerName' => $device->computer_name,
                'lastSeenAt'   => CarbonImmutable::parse($device->last_seen_at, 'UTC')->toIso8601String(),
            ];
        }

        usort($rows, fn(array $a, array $b) => $a['lastSeenAt'] <=> $b['lastSeenAt'] ?: $a['userName'] <=> $b['userName']);

        return ['devices' => $rows];
    }
}
