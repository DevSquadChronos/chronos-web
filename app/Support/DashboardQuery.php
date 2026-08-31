<?php

declare(strict_types = 1);

namespace App\Support;

class DashboardQuery
{
    public function __construct(
        public readonly int $range,
        public readonly ?int $projectId = null,
        public readonly ?string $roleSlug = null,
        public readonly ?int $userId = null,
    ) {}
}
