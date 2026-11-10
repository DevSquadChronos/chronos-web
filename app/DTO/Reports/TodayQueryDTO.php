<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

readonly class TodayQueryDTO
{
    /**
     * @param  ?array<int, int>  $visibleUserIds
     * @param  ?array<int, int>  $visibleProjectIds
     * @param  ?array<int, int>  $projectIds
     * @param  ?array<int, string>  $roleSlugs
     * @param  ?array<int, int>  $userIds
     */
    public function __construct(
        public ?array $visibleUserIds = null,
        public ?array $visibleProjectIds = null,
        public ?array $projectIds = null,
        public ?array $roleSlugs = null,
        public ?array $userIds = null,
    ) {}
}
