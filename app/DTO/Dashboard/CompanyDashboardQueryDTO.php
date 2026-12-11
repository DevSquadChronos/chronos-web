<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\Actions\Dashboard\ResolveMemberRoles;
use App\Models\Organization;
use App\Models\User;

class CompanyDashboardQueryDTO
{
    /**
     * @param list<int> $userIds
     * @param ?array<int, int> $projectIds
     * @param ?list<int> $scopeUserIds
     */
    public function __construct(
        public readonly Organization $organization,
        public readonly DashboardWindowDTO $window,
        public readonly DashboardWindowDTO $previous,
        public readonly ?string $roleSlug,
        public readonly array $userIds,
        public readonly User $viewer,
        public readonly ?array $projectIds = null,
        public readonly ?array $scopeUserIds = null,
    ) {}

    /**
     * @return array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int}>
     */
    public function trackedTime(): array
    {
        return once(fn() => app(MeasureTrackedTime::class)->perPerson($this->userIds, $this->window, $this->projectIds));
    }

    /**
     * @return array<int, array{slug: string, name: string, active: bool, expectedWeeklyHours: float}>
     */
    public function memberRoles(): array
    {
        return once(fn() => app(ResolveMemberRoles::class)->handle($this->organization, $this->userIds));
    }
}
