<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\Reports\SanitizeCsvCell;
use App\Actions\Reports\StreamCsvDownload;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildFlaggedPeriodsExport
{
    public const array HEADER = ['Person', 'Day', 'Start', 'End', 'Activity %'];

    public function __construct(
        private readonly BuildActivityBaselineReport $buildActivityBaselineReport,
        private readonly StreamCsvDownload $streamCsvDownload,
        private readonly SanitizeCsvCell $sanitizeCsvCell,
    ) {}

    public function handle(User $viewer, ReportQueryDTO $query): StreamedResponse
    {
        $rows = [];

        foreach ($this->buildActivityBaselineReport->handle($viewer, $query) as $row) {
            foreach ($row->flaggedPeriods as $period) {
                $rows[] = [$this->sanitizeCsvCell->handle($row->name), $period->date, $period->start, $period->end, (string) $period->activity];
            }
        }

        return $this->streamCsvDownload->handle(
            "chronos-flagged-periods-{$query->window->startDate}-{$query->window->endDate}.csv",
            self::HEADER,
            $rows,
        );
    }
}
