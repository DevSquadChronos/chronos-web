<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardScope;
use App\Enums\ReportTab;

class ReportQueryDTO
{
    /**
     * @param array<int, int> $peopleIds
     * @param ?array<int, int> $projectIds
     * @param ?array<int, string> $roleSlugs
     * @param array<int, int> $selectedPeopleIds
     * @param ?array<int, int> $offeredPeopleIds
     * @param ?array<int, int> $visibleProjectIds
     * @param ?array<int, int> $visiblePeopleIds
     */
    public function __construct(
        public readonly DashboardWindowDTO $window,
        public readonly ReportTab $tab,
        public readonly DashboardScope $scope,
        public readonly array $peopleIds,
        public readonly ?array $projectIds,
        public readonly ?array $roleSlugs,
        public readonly array $selectedPeopleIds,
        public readonly ?array $offeredPeopleIds,
        public readonly ?array $visibleProjectIds,
        public readonly ?array $visiblePeopleIds,
    ) {}

    public function hasPeople(): bool
    {
        return $this->peopleIds !== [];
    }

    /**
     * The projects whose time the report counts: the selected ones, or every project the viewer can see.
     *
     * @return ?array<int, int>
     */
    public function timeProjectIds(): ?array
    {
        return $this->projectIds ?? $this->visibleProjectIds;
    }
}
