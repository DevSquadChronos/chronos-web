<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * The people in scope with artificial activity in the period, each with the share of their own tracked time, highest
 * first and ties by name.
 */
class ListArtificialActivityUsers
{
    public function __construct(private readonly MeasureArtificialActivity $measureArtificialActivity) {}

    /**
     * @return array{label: string, users: list<array{id: int, name: string, avatarUrl: string|null, value: string}>}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $percents = $this->measureArtificialActivity->handle($query)['people'];

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereKey(array_keys($percents))
            ->get(['id', 'name', 'avatar', 'avatar_path'])
            ->keyBy('id');

        $rows = [];

        foreach ($percents as $userId => $percent) {
            $user = $users->get($userId);

            if ($user === null) {
                continue;
            }

            $rows[] = ['user' => $user, 'percent' => $percent];
        }

        usort($rows, fn(array $a, array $b) => $b['percent'] <=> $a['percent'] ?: $a['user']->name <=> $b['user']->name);

        return [
            'label' => SuspiciousActivityPattern::ArtificialActivity->label(),
            'users' => array_map(fn(array $row) => [
                'id'        => $row['user']->id,
                'name'      => $row['user']->name,
                'avatarUrl' => $row['user']->avatar,
                'value'     => __(':percent of tracked time', [
                    'percent' => Number::percentage($row['percent'], maxPrecision: 1, locale: app()->getLocale()),
                ]),
            ], $rows),
        ];
    }
}
