<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Models\Organization;

class CompanyDashboardQueryDTO
{
    /** @param list<int> $userIds */
    public function __construct(
        public readonly Organization $organization,
        public readonly DashboardWindowDTO $window,
        public readonly DashboardWindowDTO $previous,
        public readonly ?string $roleSlug,
        public readonly array $userIds,
    ) {}
}
