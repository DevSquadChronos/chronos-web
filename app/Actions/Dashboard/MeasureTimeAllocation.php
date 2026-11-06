<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;

class MeasureTimeAllocation
{
    private const float INSIGHT_SHARE_PERCENT = 10;

    private const float INSIGHT_TEAM_SHARE = 0.5;

    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly ResolveMemberRoles $resolveMemberRoles,
    ) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $measured = $this->measureTrackedTime->perPerson($query->userIds, $query->window);

        $tracked   = array_sum(array_column($measured, 'trackedSeconds'));
        $idle      = array_sum(array_column($measured, 'idleSeconds'));
        $idleShare = $tracked === 0 ? 0.0 : round($idle / $tracked * 100, 1);

        return [
            'trackedSeconds' => $tracked,
            'categories'     => [
                ['key' => 'project', 'seconds' => $tracked - $idle, 'sharePercent' => $tracked === 0 ? 0.0 : round(100 - $idleShare, 1)],
                ['key' => 'idle', 'seconds' => $idle, 'sharePercent' => $idleShare],
            ],
            'insight' => $this->insight($query, $measured, $idle, $idleShare),
        ];
    }

    /**
     * Idle above 10% of tracked time, with more than half of it in one team.
     *
     * @param array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int}> $measured
     *
     * @return array{sharePercent: float, team: string}|null
     */
    private function insight(CompanyDashboardQueryDTO $query, array $measured, int $idle, float $idleShare): ?array
    {
        if ($idleShare <= self::INSIGHT_SHARE_PERCENT || $idle === 0) {
            return null;
        }

        $roles  = $this->resolveMemberRoles->handle($query->organization, $query->userIds);
        $byTeam = [];

        foreach ($measured as $userId => $person) {
            if (isset($roles[$userId])) {
                $byTeam[$roles[$userId]['name']] = ($byTeam[$roles[$userId]['name']] ?? 0) + $person['idleSeconds'];
            }
        }

        arsort($byTeam);
        $team = array_key_first($byTeam);

        if ($team === null || $byTeam[$team] / $idle <= self::INSIGHT_TEAM_SHARE) {
            return null;
        }

        return ['sharePercent' => $idleShare, 'team' => (string) $team];
    }
}
