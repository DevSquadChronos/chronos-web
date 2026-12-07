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
    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(
        private readonly BuildActivityBaselineReport $buildActivityBaselineReport,
        private readonly StreamCsvDownload $streamCsvDownload,
    ) {}

    /** @return list<string> */
    public static function header(): array
    {
        return [__('Person'), __('Activity %'), __('Normal low'), __('Normal high'), __('Flagged periods')];
    }

    public function handle(User $viewer, ReportQueryDTO $query): StreamedResponse
    {
        $rows = array_map(fn(BaselineRowDTO $row): array => [
            $this->escapeFormula($row->name),
            (string) $row->activity,
            (string) $row->usual->low(),
            (string) $row->usual->high(),
            $row->usual->usual === null ? '' : (string) count($row->flaggedPeriods),
        ], $this->buildActivityBaselineReport->handle($viewer, $query));

        return $this->streamCsvDownload->handle(
            "chronos-activity-baseline-{$query->window->startDate}-{$query->window->endDate}.csv",
            self::header(),
            $rows,
        );
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
