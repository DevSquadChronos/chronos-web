<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Enums\EstimateAccuracy;
use App\Enums\EstimateGroup;

class WriteEstimatesCsv
{
    private const array HEADERS = [
        'sprint' => ['Sprint', 'Tasks'],
        'epic'   => ['Epic', 'Tasks'],
        'task'   => ['Task', 'Title', 'Project'],
    ];

    private const array NUMBER_HEADERS = ['Points', 'Estimated h', 'Tracked h', 'Difference h', 'Accuracy'];

    public function __construct(private readonly SanitizeCsvCell $sanitizeCsvCell) {}

    /**
     * @param array{group: string, rows: array<int, array<string, mixed>>, total: array<string, int|float>, unpointedCount: int} $report
     * @param resource $handle
     */
    public function handle(array $report, mixed $handle): void
    {
        $isTask = $report['group'] === EstimateGroup::Task->value;

        fputcsv($handle, [...self::HEADERS[$report['group']], ...self::NUMBER_HEADERS], escape: '');

        foreach ($report['rows'] as $row) {
            $lead = $isTask
                ? [$row['taskKey'], $row['label'], $row['project']['name'] ?? '']
                : [$row['label'], $row['taskCount']];

            fputcsv($handle, [...$this->text($lead), ...$this->figures($row), $this->accuracy($row)], escape: '');
        }

        $total = $report['total'];

        fputcsv($handle, [
            ...($isTask ? ['Total', '', ''] : ['Total', $total['taskCount']]),
            ...$this->figures($total),
            "{$total['percentOfEstimate']}% of estimate",
        ], escape: '');
    }

    /**
     * @param array<int, mixed> $cells
     * @return array<int, mixed>
     */
    private function text(array $cells): array
    {
        return array_map(fn(mixed $cell) => is_string($cell) ? $this->sanitizeCsvCell->handle($cell) : $cell, $cells);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<int, int|float>
     */
    private function figures(array $row): array
    {
        return [
            $row['points'],
            $this->hours($row['estimatedSeconds']),
            $this->hours($row['trackedSeconds']),
            $this->hours($row['differenceSeconds']),
        ];
    }

    private function hours(mixed $seconds): float
    {
        return round((int) $seconds / 3600, 1);
    }

    /** @param array<string, mixed> $row */
    private function accuracy(array $row): string
    {
        return match ($row['accuracy']) {
            EstimateAccuracy::OnPlan->value => 'On plan',
            EstimateAccuracy::Over->value   => "{$row['deviation']}% over",
            default                         => -$row['deviation'] . '% under',
        };
    }
}
