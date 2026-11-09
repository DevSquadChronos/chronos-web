<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\Reports\StreamCsvDownload;
use App\DTO\Reports\ActivityBaseline\BaselineRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildActivityBaselineExport
{
    public const array BASELINE_HEADER = ['Person', 'Activity %', 'Normal low', 'Normal high', 'Flagged periods'];

    public const array FLAGGED_PERIODS_HEADER = ['Person', 'Day', 'Start', 'End', 'Activity %'];

    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(
        private readonly BuildActivityBaselineReport $buildActivityBaselineReport,
        private readonly StreamCsvDownload $streamCsvDownload,
    ) {}

    public function baseline(User $viewer, ReportQueryDTO $query): StreamedResponse
    {
        $rows = array_map(fn(BaselineRowDTO $row): array => [
            $this->escapeFormula($row->name),
            (string) $row->activity,
            (string) $row->usual->low(),
            (string) $row->usual->high(),
            $row->usual->usual === null ? '' : (string) count($row->flaggedPeriods),
        ], $this->buildActivityBaselineReport->handle($viewer, $query));

        return $this->streamCsvDownload->handle($this->filename('activity-baseline', $query), self::BASELINE_HEADER, $rows);
    }

    public function flaggedPeriods(User $viewer, ReportQueryDTO $query): StreamedResponse
    {
        $rows = [];

        foreach ($this->buildActivityBaselineReport->handle($viewer, $query) as $row) {
            foreach ($row->flaggedPeriods as $period) {
                $rows[] = [$this->escapeFormula($row->name), $period->date, $period->start, $period->end, (string) $period->activity];
            }
        }

        return $this->streamCsvDownload->handle($this->filename('flagged-periods', $query), self::FLAGGED_PERIODS_HEADER, $rows);
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }

    private function filename(string $name, ReportQueryDTO $query): string
    {
        return "chronos-{$name}-{$query->window->startDate}-{$query->window->endDate}.csv";
    }
}
