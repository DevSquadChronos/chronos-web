<?php

declare(strict_types = 1);

namespace App\Support;

class DashboardQuery
{
    /**
     * @param ?array<int, int> $visibleProjectIds
     * @param ?array<int, int> $visibleUserIds
     */
    public function __construct(
        public readonly int $range,
        public readonly ?int $projectId = null,
        public readonly ?string $roleSlug = null,
        public readonly ?int $userId = null,
        public readonly ?array $visibleProjectIds = null,
        public readonly ?array $visibleUserIds = null,
    ) {}
}
