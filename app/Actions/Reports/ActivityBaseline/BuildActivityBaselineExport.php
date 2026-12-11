<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\Reports\SanitizeCsvCell;
use App\Actions\Reports\StreamCsvDownload;
use App\DTO\Reports\ActivityBaseline\BaselineRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildActivityBaselineExport
{
    public function __construct(
        private readonly BuildActivityBaselineReport $buildActivityBaselineReport,
        private readonly StreamCsvDownload $streamCsvDownload,
        private readonly SanitizeCsvCell $sanitizeCsvCell,
    ) {}

    /** @return list<string> */
    public static function header(): array
    {
        return [__('Person'), __('Activity %'), __('Normal low'), __('Normal high'), __('Flagged periods')];
    }

    public function handle(User $viewer, ReportQueryDTO $query): StreamedResponse
    {
        $rows = array_map(fn(BaselineRowDTO $row): array => [
            $this->sanitizeCsvCell->handle($row->name),
            (string) $row->activity,
            (string) $row->usual->low(),
            (string) $row->usual->high(),
            is_null($row->usual->usual) ? '' : (string) count($row->flaggedPeriods),
        ], $this->buildActivityBaselineReport->handle($viewer, $query));

        return $this->streamCsvDownload->handle(
            "chronos-activity-baseline-{$query->window->startDate}-{$query->window->endDate}.csv",
            self::header(),
            $rows,
        );
    }
}
