<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

class SuspiciousActivityPersonRowDTO
{
    /** @param array<string, int> $counts */
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly int $total,
        public readonly array $counts,
    ) {}

    /** @return array{userId: int, name: string, total: int, counts: array<string, int>} */
    public function toArray(): array
    {
        return [
            'userId' => $this->userId,
            'name'   => $this->name,
            'total'  => $this->total,
            'counts' => $this->counts,
        ];
    }
}
