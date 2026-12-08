<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Enums\EstimateAccuracy;
use App\Enums\EstimateGroup;

class WriteEstimatesCsv
{
    /** @return array<string, list<string>> */
    private static function headers(): array
    {
        return [
            'sprint' => [__('Sprint'), __('Tasks')],
            'epic'   => [__('Epic'), __('Tasks')],
            'task'   => [__('Task'), __('Title'), __('Project')],
        ];
    }

    /** @return list<string> */
    private static function numberHeaders(): array
    {
        return [__('Points'), __('Estimated h'), __('Tracked h'), __('Difference h'), __('Accuracy')];
    }

    public function __construct(private readonly SanitizeCsvCell $sanitizeCsvCell) {}

    /**
     * @param array{group: string, rows: array<int, array<string, mixed>>, total: array<string, int|float>, unpointedCount: int} $report
     * @param resource $handle
     */
    public function handle(array $report, mixed $handle): void
    {
        $isTask = $report['group'] === EstimateGroup::Task->value;

        fputcsv($handle, [...self::headers()[$report['group']], ...self::numberHeaders()], escape: '');

        foreach ($report['rows'] as $row) {
            $lead = $isTask
                ? [$row['taskKey'], $row['label'], $row['project']['name'] ?? '']
                : [$row['label'], $row['taskCount']];

            fputcsv($handle, [...$this->text($lead), ...$this->figures($row), $this->accuracy($row)], escape: '');
        }

        $total      = $report['total'];
        $totalLabel = (string) __('Total');

        fputcsv($handle, [
            ...($isTask ? [$totalLabel, '', ''] : [$totalLabel, $total['taskCount']]),
            ...$this->figures($total),
            (string) __(':percent% of estimate', ['percent' => $total['percentOfEstimate']]),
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
            EstimateAccuracy::OnPlan->value => __('On plan'),
            EstimateAccuracy::Over->value   => __(':deviation% over', ['deviation' => $row['deviation']]),
            default                         => __(':deviation% under', ['deviation' => -$row['deviation']]),
        };
    }
}
