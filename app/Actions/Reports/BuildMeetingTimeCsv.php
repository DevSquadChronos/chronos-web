<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\MeetingTimeReportDTO;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildMeetingTimeCsv
{
    public const array HEADER = ['Person', 'Meetings', 'Tracked', 'Share of tracked'];

    public function __construct(private readonly SanitizeCsvCell $sanitizeCsvCell) {}

    public function handle(string $filename, MeetingTimeReportDTO $report): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($report): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the meetings export.');
                }

                fputcsv($output, self::HEADER, escape: '');

                foreach ($report->rows as $row) {
                    fputcsv($output, [
                        $this->sanitizeCsvCell->handle($row->name),
                        $this->duration($row->meetingSeconds),
                        $this->duration($row->trackedSeconds),
                        $this->share($row->sharePercent),
                    ], escape: '');
                }

                fputcsv($output, [
                    'Total',
                    $this->duration($report->totalMeetingSeconds),
                    $this->duration($report->totalTrackedSeconds),
                    $this->share($report->totalSharePercent),
                ], escape: '');

                fclose($output);
            },
            $filename,
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    private function duration(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);

        return sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }

    private function share(?int $percent): string
    {
        return $percent === null ? '' : $percent . '%';
    }
}
