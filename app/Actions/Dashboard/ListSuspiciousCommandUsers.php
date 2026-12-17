<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The people in scope with at least one suspicious command event that started inside the period, most events first
 * and ties by name. Counts the same events as the dashboard card.
 */
class ListSuspiciousCommandUsers
{
    /**
     * @return array{label: string, users: list<array{id: int, name: string, avatarUrl: string|null, value: string}>}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $eventsByUser = SuspiciousActivityEvent::query()
            ->forPeopleBetween($query->userIds, $query->window->from, $query->window->to)
            ->where('pattern', SuspiciousActivityPattern::SuspiciousCommand)
            ->toBase()
            ->selectRaw('user_id, COUNT(*) as events')
            ->groupBy('user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->events]);

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey($eventsByUser->keys()->all())
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $rows = [];

        foreach ($eventsByUser as $userId => $events) {
            $user = $users->get($userId);

            if ($user === null) {
                continue;
            }

            $rows[] = ['user' => $user, 'events' => $events];
        }

        usort($rows, fn(array $a, array $b) => $b['events'] <=> $a['events'] ?: $a['user']->name <=> $b['user']->name);

        return [
            'label' => SuspiciousActivityPattern::SuspiciousCommand->label(),
            'users' => array_map(fn(array $row) => [
                'id'        => $row['user']->id,
                'name'      => $row['user']->name,
                'avatarUrl' => $row['user']->avatar,
                'value'     => trans_choice('{1} :count event|[2,*] :count events', $row['events'], ['count' => $row['events']]),
            ], $rows),
        ];
    }
}
