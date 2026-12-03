<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\BuildDashboardExportRows;
use App\DTO\Reports\OverviewPersonDTO;
use App\DTO\Reports\OverviewReportDTO;
use App\Enums\OverviewDayState;
use App\Enums\OverviewExport;
use App\Enums\OverviewSortColumn;
use App\Enums\ReportFlag;
use App\Enums\SortDirection;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadOverviewCsv
{
    /** @return list<string> */
    public static function activitySummaryHeader(): array
    {
        return [__('Person'), __('Tracked'), __('Idle %'), __('Idle'), __('Meeting %'), __('Meeting'), __('Activity %'), __('Manual'), __('Flags')];
    }

    public function handle(OverviewExport $export, OverviewReportDTO $report, OverviewSortColumn $sort, SortDirection $direction, string $filename): StreamedResponse
    {
        $rows = match ($export) {
            OverviewExport::ActivitySummary => $this->activitySummaryRows($report, $sort, $direction),
            OverviewExport::HoursByDay      => $this->hoursByDayRows($report),
        };

        return response()->streamDownload(
            function () use ($rows): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the overview export.');
                }

                foreach ($rows as $row) {
                    fputcsv($output, $row, escape: '');
                }

                fclose($output);
            },
            $filename,
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /** @return list<list<int|string>> */
    private function activitySummaryRows(OverviewReportDTO $report, OverviewSortColumn $sort, SortDirection $direction): array
    {
        return [
            self::activitySummaryHeader(),
            ...array_map(fn(OverviewPersonDTO $person) => [
                $this->escapeFormula($person->name),
                $this->duration($person->trackedSeconds),
                $person->idlePercent(),
                $this->duration($person->idleSeconds),
                $person->meetingPercent(),
                $this->duration($person->meetingSeconds),
                $person->activityPercent ?? '',
                $this->duration($person->manualSeconds),
                implode('; ', array_map(fn(ReportFlag $flag) => $flag->label(), $person->flags)),
            ], $this->sorted($report->people, $sort, $direction)),
        ];
    }

    /** @return list<list<string>> */
    private function hoursByDayRows(OverviewReportDTO $report): array
    {
        return [
            [__('Person'), ...array_column($report->days, 'date')],
            ...array_map(fn(OverviewPersonDTO $person) => [
                $this->escapeFormula($person->name),
                ...array_map(fn(array $day) => $this->hoursByDayCell($day), $person->days),
            ], $this->sorted($report->people, OverviewSortColumn::Person, SortDirection::Asc)),
        ];
    }

    /**
     * A PTO day keeps the hours worked on it next to the PTO label, so the grid never hides tracked time.
     *
     * @param array{seconds: int, ptoSeconds: int, state: OverviewDayState} $day
     */
    private function hoursByDayCell(array $day): string
    {
        if ($day['state'] !== OverviewDayState::Pto) {
            return $this->hours($day['seconds']);
        }

        $ptoLabel = __('PTO (:hours)', ['hours' => (float) number_format($day['ptoSeconds'] / 3600, 1, '.', '') . 'h']);

        return $day['seconds'] === 0 ? $ptoLabel : $ptoLabel . ' + ' . $this->hours($day['seconds']);
    }

    /**
     * @param list<OverviewPersonDTO> $people
     * @return list<OverviewPersonDTO>
     */
    private function sorted(array $people, OverviewSortColumn $sort, SortDirection $direction): array
    {
        $sign = $direction === SortDirection::Asc ? 1 : -1;

        usort($people, function (OverviewPersonDTO $a, OverviewPersonDTO $b) use ($sort, $sign): int {
            $byName = strcasecmp($a->name, $b->name);
            $valueA = $this->sortValue($a, $sort);
            $valueB = $this->sortValue($b, $sort);

            if ($valueA === null || $valueB === null) {
                return $valueA === $valueB ? $byName : ($valueA === null ? 1 : -1);
            }

            return $sign * ($valueA <=> $valueB) ?: $byName;
        });

        return $people;
    }

    private function sortValue(OverviewPersonDTO $person, OverviewSortColumn $sort): int | string | null
    {
        return match ($sort) {
            OverviewSortColumn::Person   => mb_strtolower($person->name),
            OverviewSortColumn::Tracked  => $person->trackedSeconds,
            OverviewSortColumn::Idle     => $person->idlePercent(),
            OverviewSortColumn::Activity => $person->activityPercent,
            OverviewSortColumn::Manual   => $person->manualSeconds,
            OverviewSortColumn::Flags    => count($person->flags),
        };
    }

    private function duration(int $seconds): string
    {
        return sprintf('%dh %02dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    private function hours(int $seconds): string
    {
        return $seconds === 0 ? '0' : number_format($seconds / 3600, 1, '.', '');
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), BuildDashboardExportRows::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
