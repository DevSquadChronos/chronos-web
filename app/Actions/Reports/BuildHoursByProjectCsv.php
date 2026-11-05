<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\HoursByProjectDTO;
use App\Enums\HoursByProjectGroup;
use Generator;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildHoursByProjectCsv
{
    private const array HEADER = ['Project', 'Person', 'Tracked', 'Sync pending'];

    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    public function handle(HoursByProjectDTO $data, HoursByProjectGroup $group, string $filename): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($data, $group): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the hours by project export.');
                }

                fputcsv($output, self::HEADER, escape: '');

                foreach ($this->rows($data, $group) as $row) {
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

    /** @return Generator<int, list<string>> */
    private function rows(HoursByProjectDTO $data, HoursByProjectGroup $group): Generator
    {
        if ($group === HoursByProjectGroup::Person) {
            $pending = array_combine(
                array_column($data->projects, 'id'),
                array_map(fn(array $project) => $project['sync']['pendingSeconds'], $data->projects),
            );

            foreach ($data->people as $person) {
                foreach ($person['projects'] as $project) {
                    yield $this->row($project['name'], $person['name'], $project['seconds'], $pending[$project['id']] ?? 0);
                }
            }

            return;
        }

        foreach ($data->projects as $project) {
            foreach ($project['people'] as $person) {
                yield $this->row($project['name'], $person['name'], $person['seconds'], $project['sync']['pendingSeconds']);
            }
        }
    }

    /** @return list<string> */
    private function row(string $project, string $person, int $trackedSeconds, int $pendingSeconds): array
    {
        return [
            $this->escapeFormula($project),
            $this->escapeFormula($person),
            $this->duration($trackedSeconds),
            $this->duration($pendingSeconds),
        ];
    }

    private function duration(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
