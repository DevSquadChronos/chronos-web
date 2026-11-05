<?php

declare(strict_types = 1);

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a CSV file download, the way every Chronos export is sent.
 */
final class CsvDownload
{
    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param list<string> $header
     * @param iterable<int, list<string>> $rows
     */
    public static function stream(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($header, $rows): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the CSV export.');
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

    /**
     * Stops spreadsheets from running user text as a formula.
     */
    public static function escape(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
