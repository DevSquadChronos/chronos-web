<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;

class MeasureTeamUtilization
{
    public const int TARGET_PERCENT = 80;

    private const int UNDER_CAPACITY_BELOW = 70;

    private const int OVER_CAPACITY_ABOVE = 90;

    private const int WORKDAYS_PER_WEEK = 5;

    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly ResolveMemberRoles $resolveMemberRoles,
    ) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $members  = array_filter($this->resolveMemberRoles->handle($query->organization, $query->userIds), fn(array $member) => $member['active']);
        $measured = $this->measureTrackedTime->perPerson(array_keys($members), $query->window);
        $teams    = [];

        foreach ($members as $userId => $member) {
            $team = $teams[$member['slug']] ?? ['slug' => $member['slug'], 'name' => $member['name'], 'trackedSeconds' => 0, 'expectedSeconds' => 0];

            $team['trackedSeconds'] += $measured[$userId]['trackedSeconds'] ?? 0;
            $team['expectedSeconds'] += (int) round($member['expectedWeeklyHours'] / self::WORKDAYS_PER_WEEK * $query->window->weekdays() * 3600);

            $teams[$member['slug']] = $team;
        }

        $rows = array_map(function (array $team): array {
            $percent = $team['expectedSeconds'] === 0 ? null : round($team['trackedSeconds'] / $team['expectedSeconds'] * 100, 1);

            return [...$team, 'percent' => $percent, 'flag' => $this->flag($percent)];
        }, array_values($teams));

        usort($rows, fn(array $a, array $b) => ($b['percent'] ?? -1) <=> ($a['percent'] ?? -1) ?: strcmp($a['name'], $b['name']));

        return ['targetPercent' => self::TARGET_PERCENT, 'teams' => $rows];
    }

    private function flag(?float $percent): ?string
    {
        return match (true) {
            $percent === null                     => null,
            $percent < self::UNDER_CAPACITY_BELOW => 'under',
            $percent > self::OVER_CAPACITY_ABOVE  => 'over',
            default                               => null,
        };
    }
}
