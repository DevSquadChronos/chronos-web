<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ManualTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportManualTimeSummary
{
    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(
        private readonly BuildManualTimeSummary $buildManualTimeSummary,
        private readonly StreamCsvDownload $streamCsvDownload,
    ) {}

    /** @return list<string> */
    public static function header(): array
    {
        return [__('Person'), __('Manual time'), __('Tracked time'), __('Manual share'), __('Edits'), __('High manual')];
    }

    public function handle(ReportQueryDTO $query): StreamedResponse
    {
        $summary = $this->buildManualTimeSummary->handle($query);

        $rows = array_map(fn(ManualTimeRowDTO $row) => [
            $this->escapeFormula($row->name),
            $this->duration($row->manualSeconds),
            $this->duration($row->trackedSeconds),
            $this->share($row->share),
            (string) $row->edits,
            $row->isHighManual ? __('Yes') : __('No'),
        ], $summary->rows);

        $rows[] = [
            __('Total'),
            $this->duration($summary->totals['manualSeconds']),
            $this->duration($summary->totals['trackedSeconds']),
            $this->share($summary->totals['share']),
            (string) $summary->totals['edits'],
            $summary->totals['isHighManual'] ? __('Yes') : __('No'),
        ];

        return $this->streamCsvDownload->handle(
            "chronos-manual-time-{$query->window->startDate}-{$query->window->endDate}.csv",
            self::header(),
            $rows,
        );
    }

    private function duration(int $seconds): string
    {
        return sprintf('%dh %dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    private function share(?float $share): string
    {
        return $share === null ? '—' : number_format($share, 1) . '%';
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
