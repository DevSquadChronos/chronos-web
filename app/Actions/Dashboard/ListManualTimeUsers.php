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
        $manualSeconds = collect($query->trackedTime())
            ->map(fn(array $person) => $person['manualSeconds'])
            ->filter(fn(int $seconds) => $seconds > 0)
            ->sortDesc();

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey($manualSeconds->keys()->all())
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
            ];
        }

        return [
            'label' => 'people with manually adjusted time',
            'users' => $rows,
        ];
    }

    private function formatDuration(int $seconds): string
    {
        $hours   = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours === 0) {
            return "{$minutes}m manual";
        }

        return $minutes === 0 ? "{$hours}h manual" : "{$hours}h {$minutes}m manual";
    }
}
