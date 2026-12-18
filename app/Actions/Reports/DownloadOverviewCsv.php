<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\OverviewPersonDTO;
use App\DTO\Reports\OverviewReportDTO;
use App\Enums\OverviewDayState;
use App\Enums\OverviewExport;
use App\Enums\OverviewSortColumn;
use App\Enums\ReportFlag;
use App\Enums\SortDirection;
use Symfony\Component\HttpFoundation\StreamedResponse;

readonly class DownloadOverviewCsv
{
    /** @return list<string> */
    public static function activitySummaryHeader(): array
    {
        return [__('Person'), __('Tracked'), __('Idle %'), __('Idle'), __('Meeting %'), __('Meeting'), __('Activity %'), __('Manual'), __('Flags')];
    }

    public function __construct(
        private StreamCsvDownload $streamCsvDownload,
        private SanitizeCsvCell   $sanitizeCsvCell,
    ) {}

    public function handle(OverviewExport $export, OverviewReportDTO $report, OverviewSortColumn $sort, SortDirection $direction, string $filename): StreamedResponse
    {
        return match ($export) {
            OverviewExport::ActivitySummary => $this->streamCsvDownload->handle($filename, self::activitySummaryHeader(), $this->activitySummaryRows($report, $sort, $direction)),
            OverviewExport::HoursByDay      => $this->streamCsvDownload->handle($filename, [__('Person'), ...array_column($report->days, 'date')], $this->hoursByDayRows($report)),
        };
    }

    /** @return list<list<string>> */
    private function activitySummaryRows(OverviewReportDTO $report, OverviewSortColumn $sort, SortDirection $direction): array
    {
        return array_map(fn(OverviewPersonDTO $person) => [
            $this->sanitizeCsvCell->handle($person->name),
            $this->duration($person->trackedSeconds),
            (string) $person->idlePercent(),
            $this->duration($person->idleSeconds),
            (string) $person->meetingPercent(),
            $this->duration($person->meetingSeconds),
            (string) ($person->activityPercent ?? ''),
            $this->duration($person->manualSeconds),
            implode('; ', array_map(fn(ReportFlag $flag) => $flag->label(), $person->flags)),
        ], $this->sorted($report->people, $sort, $direction));
    }

    /** @return list<list<string>> */
    private function hoursByDayRows(OverviewReportDTO $report): array
    {
        return array_map(fn(OverviewPersonDTO $person) => [
            $this->sanitizeCsvCell->handle($person->name),
            ...array_map(fn(array $day) => $this->hoursByDayCell($day), $person->days),
        ], $this->sorted($report->people, OverviewSortColumn::Person, SortDirection::Asc));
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

        usort($people, function (OverviewPersonDTO $firstRow, OverviewPersonDTO $secondRow) use ($sort, $sign): int {
            $byName = strcasecmp($firstRow->name, $secondRow->name);
            $valueA = $this->sortValue($firstRow, $sort);
            $valueB = $this->sortValue($secondRow, $sort);

            if (is_null($valueA) && is_null($valueB)) {
                return $byName;
            }

            if (is_null($valueA) || is_null($valueB)) {
                return is_null($valueA) ? 1 : -1;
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
}
