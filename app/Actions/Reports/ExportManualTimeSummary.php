<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ManualTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportManualTimeSummary
{
    public const array HEADER = ['Person', 'Manual time', 'Tracked time', 'Manual share', 'Edits', 'High manual'];

    public function __construct(
        private readonly BuildManualTimeSummary $buildManualTimeSummary,
        private readonly StreamCsvDownload $streamCsvDownload,
        private readonly SanitizeCsvCell $sanitizeCsvCell,
    ) {}

    public function handle(ReportQueryDTO $query): StreamedResponse
    {
        $summary = $this->buildManualTimeSummary->handle($query);

        $rows = array_map(fn(ManualTimeRowDTO $row) => [
            $this->sanitizeCsvCell->handle($row->name),
            $this->duration($row->manualSeconds),
            $this->duration($row->trackedSeconds),
            $this->share($row->share),
            (string) $row->edits,
            $row->isHighManual ? 'Yes' : 'No',
        ], $summary->rows);

        $rows[] = [
            'Total',
            $this->duration($summary->totals['manualSeconds']),
            $this->duration($summary->totals['trackedSeconds']),
            $this->share($summary->totals['share']),
            (string) $summary->totals['edits'],
            $summary->totals['isHighManual'] ? 'Yes' : 'No',
        ];

        return $this->streamCsvDownload->handle(
            "chronos-manual-time-{$query->window->startDate}-{$query->window->endDate}.csv",
            self::HEADER,
            $rows,
        );
    }

    private function duration(int $seconds): string
    {
        return sprintf('%dh %dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    private function share(?float $share): string
    {
        return is_null($share) ? '—' : number_format($share, 1) . '%';
    }
}
