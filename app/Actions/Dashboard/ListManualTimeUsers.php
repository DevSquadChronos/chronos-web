<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Models\User;
use Illuminate\Support\Collection;

class ListManualTimeUsers
{
    /**
     * @return array{label: string, users: list<array{id: int, name: string, avatarUrl: string|null, value: string}>}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $manualSeconds = array_filter(
            array_map(fn(array $person) => $person['manualSeconds'], $query->trackedTime()),
            fn(int $seconds) => $seconds > 0,
        );

        if ($manualSeconds === []) {
            return ['label' => __('people with manually adjusted time'), 'users' => []];
        }

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey(array_keys($manualSeconds))
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $rows = [];

        foreach ($manualSeconds as $userId => $seconds) {
            $user = $users->get($userId);

            if ($user === null) {
                continue;
            }

            $rows[] = [
                'id'        => $user->id,
                'name'      => $user->name,
                'avatarUrl' => $user->avatar,
                'value'     => $this->formatDuration($seconds),
                'seconds'   => $seconds,
            ];
        }

        usort($rows, fn(array $a, array $b) => $b['seconds'] <=> $a['seconds'] ?: $a['name'] <=> $b['name']);

        return [
            'label' => __('people with manually adjusted time'),
            'users' => array_map(fn(array $row) => [
                'id'        => $row['id'],
                'name'      => $row['name'],
                'avatarUrl' => $row['avatarUrl'],
                'value'     => $row['value'],
            ], $rows),
        ];
    }

    private function formatDuration(int $seconds): string
    {
        $hours   = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours === 0) {
            return __(':duration manual', ['duration' => "{$minutes}m"]);
        }

        return __(':duration manual', ['duration' => $minutes === 0 ? "{$hours}h" : "{$hours}h {$minutes}m"]);
    }
}
