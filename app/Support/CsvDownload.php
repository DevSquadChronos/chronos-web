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

                fwrite($output, self::line($header));

                foreach ($rows as $row) {
                    fwrite($output, self::line($row));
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
     * One CSV line; a value is quoted only when it holds a comma, a quote or a line break, like the prototype's export.
     *
     * @param list<string> $values
     */
    private static function line(array $values): string
    {
        $cells = array_map(
            fn(string $value): string => preg_match('/[",\r\n]/', $value) === 1 ? '"' . str_replace('"', '""', $value) . '"' : $value,
            $values,
        );

        return implode(',', $cells) . "\n";
    }

    /**
     * Stops spreadsheets from running user text as a formula.
     */
    public static function escape(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
