<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Exceptions\Reports\CsvOutputStreamUnavailable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StreamCsvDownload
{
    /**
     * @param list<string> $header
     * @param iterable<int, list<string>> $rows
     */
    public function handle(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($filename, $header, $rows): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new CsvOutputStreamUnavailable("Unable to open the output stream for {$filename}.");
                }

                fputcsv($output, $header, escape: '');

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
}
