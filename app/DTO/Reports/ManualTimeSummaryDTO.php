<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

class ManualTimeSummaryDTO
{
    /**
     * @param list<ManualTimeRowDTO> $rows
     * @param array{manualSeconds: int, trackedSeconds: int, share: ?float, isHighManual: bool, edits: int} $totals
     */
    public function __construct(
        public readonly array $rows,
        public readonly array $totals,
    ) {}

    /**
     * @return array{
     *     rows: list<array{userId: int, name: string, manualSeconds: int, trackedSeconds: int, share: float, isHighManual: bool, edits: int}>,
     *     totals: array{manualSeconds: int, trackedSeconds: int, share: ?float, isHighManual: bool, edits: int}
     * }
     */
    public function toArray(): array
    {
        return [
            'rows'   => array_map(fn(ManualTimeRowDTO $row) => $row->toArray(), $this->rows),
            'totals' => $this->totals,
        ];
    }
}
