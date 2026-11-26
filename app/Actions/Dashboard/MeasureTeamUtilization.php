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
        private readonly ResolveMemberRoles $resolveMemberRoles,
        private readonly MeasureTrackedTime $measureTrackedTime,
    ) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $members  = array_filter($this->resolveMemberRoles->handle($query->organization, $query->userIds), fn(array $member) => $member['active']);
        $measured = $this->endedTrackedTime($query);
        $workdays = count($query->window->endedWorkdays());
        $teams    = [];

        foreach ($members as $userId => $member) {
            $team = $teams[$member['slug']] ?? ['slug' => $member['slug'], 'name' => $member['name'], 'trackedSeconds' => 0, 'expectedSeconds' => 0];

            $team['trackedSeconds'] += $measured[$userId]['trackedSeconds'] ?? 0;
            $team['expectedSeconds'] += (int) round($member['expectedWeeklyHours'] / self::WORKDAYS_PER_WEEK * $workdays * 3600);

            $teams[$member['slug']] = $team;
        }

        $rows = array_map(function (array $team): array {
            $percent = $team['expectedSeconds'] === 0 ? null : round($team['trackedSeconds'] / $team['expectedSeconds'] * 100, 1);

            return [...$team, 'percent' => $percent, 'flag' => $this->flag($percent)];
        }, array_values($teams));

        usort($rows, fn(array $firstTeam, array $secondTeam) => ($secondTeam['percent'] ?? -1) <=> ($firstTeam['percent'] ?? -1) ?: strcmp($firstTeam['name'], $secondTeam['name']));

        return ['targetPercent' => self::TARGET_PERCENT, 'teams' => $rows];
    }

    /**
     * @return array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int}>
     */
    private function endedTrackedTime(CompanyDashboardQueryDTO $query): array
    {
        $ended = $query->window->endedSoFar();

        return match (true) {
            $ended === null                                                            => [],
            $ended->endDate === $query->window->endDate && $query->projectIds === null => $query->trackedTime(),
            default                                                                    => $this->measureTrackedTime->perPerson($query->userIds, $ended),
        };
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
