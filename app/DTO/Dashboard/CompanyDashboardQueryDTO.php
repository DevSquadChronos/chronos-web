<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\Models\Organization;
use App\Models\User;

class CompanyDashboardQueryDTO
{
    /** @param list<int> $userIds */
    public function __construct(
        public readonly Organization $organization,
        public readonly DashboardWindowDTO $window,
        public readonly DashboardWindowDTO $previous,
        public readonly ?string $roleSlug,
        public readonly array $userIds,
        public readonly User $viewer,
    ) {}

    /**
     * @return array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int}>
     */
    public function trackedTime(): array
    {
        return once(fn() => app(MeasureTrackedTime::class)->perPerson($this->userIds, $this->window));
    }
}
