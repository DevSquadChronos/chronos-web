<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Enums\DashboardScope;

class AdminDashboardQueryDTO
{
    /**
     * @param ?array<int, int> $projectIds
     * @param ?array<int, string> $roleSlugs
     * @param ?array<int, int> $visibleProjectIds
     * @param ?array<int, int> $visibleUserIds
     */
    public function __construct(
        public readonly DashboardScope $scope,
        public readonly int $range,
        public readonly ?array $projectIds = null,
        public readonly ?array $roleSlugs = null,
        public readonly ?int $userId = null,
        public readonly ?array $visibleProjectIds = null,
        public readonly ?array $visibleUserIds = null,
    ) {}
}
