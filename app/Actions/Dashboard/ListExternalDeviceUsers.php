<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\UsbDeviceAction;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use Illuminate\Support\Collection;

class ListExternalDeviceUsers
{
    /**
     * @return array{label: string, users: list<array{id: int, name: string, avatarUrl: string|null, value: string}>}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $format = new UsbDeviceEvent()->getDateFormat();

        $connectionsByUser = UsbDeviceEvent::query()
            ->whereIn('user_id', $query->userIds)
            ->where('action', UsbDeviceAction::Connected)
            ->where('occurred_at', '>=', $query->window->from->format($format))
            ->where('occurred_at', '<', $query->window->to->format($format))
            ->toBase()
            ->selectRaw('user_id, COUNT(*) as connections')
            ->groupBy('user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->connections]);

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey($connectionsByUser->keys()->all())
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $rows = [];

        foreach ($connectionsByUser as $userId => $connections) {
            $user = $users->get($userId);

            if ($user === null) {
                continue;
            }

            $rows[] = ['user' => $user, 'connections' => $connections];
        }

        usort($rows, fn(array $a, array $b) => $b['connections'] <=> $a['connections'] ?: $a['user']->name <=> $b['user']->name);

        return [
            'label' => __('people who connected an external device'),
            'users' => array_map(fn(array $row) => [
                'id'        => $row['user']->id,
                'name'      => $row['user']->name,
                'avatarUrl' => $row['user']->avatar,
                'value'     => trans_choice('{1} :count connection|[2,*] :count connections', $row['connections'], ['count' => $row['connections']]),
            ], $rows),
        ];
    }
}
