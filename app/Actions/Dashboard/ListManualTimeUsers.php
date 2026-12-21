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
        $label         = __('people with manually adjusted time');
        $manualSeconds = array_filter(
            array_map(fn(array $person) => $person['manualSeconds'], $query->trackedTime()),
            fn(int $seconds) => $seconds > 0,
        );

        if ($manualSeconds === []) {
            return ['label' => $label, 'users' => []];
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

            $rows[] = ['user' => $user, 'seconds' => $seconds];
        }

        usort($rows, fn(array $a, array $b) => $b['seconds'] <=> $a['seconds'] ?: $a['user']->name <=> $b['user']->name);

        return [
            'label' => $label,
            'users' => array_map(fn(array $row) => [
                'id'        => $row['user']->id,
                'name'      => $row['user']->name,
                'avatarUrl' => $row['user']->avatar,
                'value'     => $this->formatDuration($row['seconds']),
            ], $rows),
        ];
    }

    private function formatDuration(int $seconds): string
    {
        $hours   = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $duration = match (true) {
            $hours === 0   => "{$minutes}m",
            $minutes === 0 => "{$hours}h",
            default        => "{$hours}h {$minutes}m",
        };

        return __(':duration manual', ['duration' => $duration]);
    }
}
