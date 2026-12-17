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
     * Each row is keyed by device, with the member's name, the computer name as detail and the last check-in as value.
     *
     * @return array{label: string, users: list<array{id: int, name: string, avatarUrl: string|null, value: string, detail: string}>}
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
                'id'        => (int) $device->id,
                'name'      => $user->name,
                'avatarUrl' => $user->avatar,
                'value'     => CarbonImmutable::parse($device->last_seen_at, 'UTC')->toIso8601String(),
                'detail'    => $device->computer_name ?? __('Unknown computer'),
            ];
        }

        usort($rows, fn(array $firstRow, array $secondRow): int => $firstRow['value'] <=> $secondRow['value'] ?: $firstRow['name'] <=> $secondRow['name']);

        return [
            'label' => __('computers that did not report'),
            'users' => $rows,
        ];
    }
}
