<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

class SuspiciousActivityReportDTO
{
    /**
     * @param list<SuspiciousActivityPatternTotalDTO> $patterns
     * @param list<array{date: string, counts: array<string, int>}> $days
     * @param list<SuspiciousActivityPersonRowDTO> $people
     */
    public function __construct(
        public readonly int $totalEvents,
        public readonly int $usersInScope,
        public readonly ?float $eventsPerUser,
        public readonly array $patterns,
        public readonly array $days,
        public readonly array $people,
    ) {}

    /**
     * @return array{
     *     totalEvents: int,
     *     usersInScope: int,
     *     eventsPerUser: ?float,
     *     patterns: list<array{pattern: string, label: string, description: string, count: int}>,
     *     days: list<array{date: string, counts: array<string, int>}>,
     *     people: list<array{userId: int, name: string, total: int, counts: array<string, int>}>
     * }
     */
    public function toArray(): array
    {
        return [
            'totalEvents'   => $this->totalEvents,
            'usersInScope'  => $this->usersInScope,
            'eventsPerUser' => $this->eventsPerUser,
            'patterns'      => array_map(fn(SuspiciousActivityPatternTotalDTO $total) => $total->toArray(), $this->patterns),
            'days'          => $this->days,
            'people'        => array_map(fn(SuspiciousActivityPersonRowDTO $row) => $row->toArray(), $this->people),
        ];
    }
}
