<?php

declare(strict_types = 1);

namespace App\DTO\Security;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\SecurityEventStatus;
use App\Enums\SecurityEventType;
use App\Enums\SecurityPeriod;
use App\Enums\SecuritySortColumn;
use App\Enums\SortDirection;

class SecurityFiltersDTO
{
    public function __construct(
        public readonly DashboardWindowDTO $window,
        public readonly SecurityPeriod $period,
        public readonly ?SecurityEventType $type,
        public readonly ?int $personId,
        public readonly ?SecurityEventStatus $status,
        public readonly ?string $search,
        public readonly SecuritySortColumn $sort,
        public readonly SortDirection $direction,
    ) {}

    /** @return array{period: string, start: string, end: string, type: ?string, person: ?int, status: ?string, search: ?string, sort: string, direction: string} */
    public function toArray(): array
    {
        return [
            'period'    => $this->period->value,
            'start'     => $this->window->startDate,
            'end'       => $this->window->endDate,
            'type'      => $this->type?->value,
            'person'    => $this->personId,
            'status'    => $this->status?->value,
            'search'    => $this->search,
            'sort'      => $this->sort->value,
            'direction' => $this->direction->value,
        ];
    }
}
