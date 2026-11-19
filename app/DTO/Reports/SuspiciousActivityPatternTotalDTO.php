<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

use App\Enums\SuspiciousActivityPattern;

class SuspiciousActivityPatternTotalDTO
{
    public function __construct(
        public readonly SuspiciousActivityPattern $pattern,
        public readonly int $count,
    ) {}

    /** @return array{pattern: string, label: string, description: string, count: int} */
    public function toArray(): array
    {
        return [
            'pattern'     => $this->pattern->value,
            'label'       => $this->pattern->label(),
            'description' => $this->pattern->description(),
            'count'       => $this->count,
        ];
    }
}
