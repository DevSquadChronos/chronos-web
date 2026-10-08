<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Enums\DashboardScope;

class TeamDashboardQueryDTO
{
    /**
     * @param array<int, int> $peopleIds
     * @param ?array<int, int> $timeProjectIds
     * @param ?array<int, int> $screencastPeopleIds
     * @param ?array<int, int> $projectIds
     * @param ?array<int, string> $roleSlugs
     * @param array<int, int> $selectedPeopleIds
     * @param ?array<int, int> $offeredPeopleIds
     * @param ?array<int, int> $visibleProjectIds
     */
    public function __construct(
        public readonly DashboardWindowDTO $window,
        public readonly DashboardScope $scope,
        public readonly array $peopleIds,
        public readonly ?array $timeProjectIds,
        public readonly ?array $screencastPeopleIds,
        public readonly ?array $projectIds,
        public readonly ?array $roleSlugs,
        public readonly array $selectedPeopleIds,
        public readonly ?array $offeredPeopleIds,
        public readonly ?array $visibleProjectIds,
    ) {}

    public function canFilterByRole(): bool
    {
        return $this->scope === DashboardScope::Organization;
    }

    public function canViewTeamScreencasts(): bool
    {
        return $this->screencastPeopleIds !== null;
    }
}
