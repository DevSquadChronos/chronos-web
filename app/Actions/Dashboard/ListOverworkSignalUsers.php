<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\OverworkSignal;
use App\Models\User;
use Illuminate\Support\Collection;

class ListOverworkSignalUsers
{
    public function __construct(private readonly DetectOverworkSignals $detectOverworkSignals) {}

    /**
     * @return array{signal: string, label: string, users: list<array{id: int, name: string, avatarUrl: string|null, value: string}>}
     */
    public function handle(CompanyDashboardQueryDTO $query, OverworkSignal $signal): array
    {
        $flagged = $this->detectOverworkSignals->usersFor($query, $signal);

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey(array_column($flagged, 'user_id'))
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $rows = [];

        foreach ($flagged as $row) {
            $user = $users->get($row['user_id']);

            if ($user === null) {
                continue;
            }

            $rows[] = [
                'id'        => $user->id,
                'name'      => $user->name,
                'avatarUrl' => $user->avatar,
                'value'     => $row['value'],
                'severity'  => $row['severity'],
            ];
        }

        usort($rows, fn(array $a, array $b) => $b['severity'] <=> $a['severity'] ?: $a['name'] <=> $b['name']);

        return [
            'signal' => $signal->value,
            'label'  => $signal->label(),
            'users'  => array_map(fn(array $row) => [
                'id'        => $row['id'],
                'name'      => $row['name'],
                'avatarUrl' => $row['avatarUrl'],
                'value'     => $row['value'],
            ], $rows),
        ];
    }
}
