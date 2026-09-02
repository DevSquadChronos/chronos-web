<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

class DashboardVisibilityDTO
{
    /**
     * @param  ?array<int, int>  $projectIds
     * @param  ?array<int, int>  $userIds
     */
    public function __construct(
        public readonly ?array $projectIds,
        public readonly ?array $userIds,
        public readonly bool $canFilterByPerson,
        public readonly bool $canFilterByRole,
    ) {}

    public static function full(): self
    {
        return new self(projectIds: null, userIds: null, canFilterByPerson: true, canFilterByRole: true);
    }

    /**
     * @param  array<int, int>  $projectIds
     * @param  array<int, int>  $userIds
     */
    public static function manager(array $projectIds, array $userIds): self
    {
        return new self(projectIds: $projectIds, userIds: $userIds, canFilterByPerson: true, canFilterByRole: false);
    }

    /**
     * @param  array<int, int>  $projectIds
     * @param  array<int, int>  $userIds
     */
    public static function member(array $projectIds, array $userIds): self
    {
        return new self(projectIds: $projectIds, userIds: $userIds, canFilterByPerson: false, canFilterByRole: false);
    }
}
