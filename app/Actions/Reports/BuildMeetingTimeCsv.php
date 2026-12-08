<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\MeetingTimeReportDTO;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildMeetingTimeCsv
{
    public function __construct(
        private readonly StreamCsvDownload $streamCsvDownload,
        private readonly SanitizeCsvCell $sanitizeCsvCell,
    ) {}

    /** @return list<string> */
    public static function header(): array
    {
        return [__('Person'), __('Meetings'), __('Tracked'), __('Share of tracked')];
    }

    public function handle(string $filename, MeetingTimeReportDTO $report): StreamedResponse
    {
        return $this->streamCsvDownload->handle($filename, self::header(), $this->rows($report));
    }

    /** @return Generator<int, list<string>> */
    private function rows(MeetingTimeReportDTO $report): Generator
    {
        foreach ($report->rows as $row) {
            yield [
                $this->sanitizeCsvCell->handle($row->name),
                $this->duration($row->meetingSeconds),
                $this->duration($row->trackedSeconds),
                $this->share($row->sharePercent),
            ];
        }

        yield [
            __('Total'),
            $this->duration($report->totalMeetingSeconds),
            $this->duration($report->totalTrackedSeconds),
            $this->share($report->totalSharePercent),
        ];
    }

    private function duration(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);

        return sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }

    private function share(?int $percent): string
    {
        return is_null($percent) ? '' : $percent . '%';
    }
}
