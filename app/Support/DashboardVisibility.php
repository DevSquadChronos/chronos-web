<?php

declare(strict_types = 1);

namespace App\Support;

use App\Enums\DashboardScope;

class DashboardVisibility
{
    /**
     * @param ?array<int, int> $projectIds
     * @param ?array<int, int> $userIds
     */
    public function __construct(
        public readonly DashboardScope $scope,
        public readonly ?array $projectIds,
        public readonly ?array $userIds,
        public readonly bool $canFilterByPerson,
        public readonly bool $canFilterByRole,
    ) {}
}
