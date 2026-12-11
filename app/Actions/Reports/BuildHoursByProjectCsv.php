<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\HoursByProjectDTO;
use App\Enums\HoursByProjectGroup;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildHoursByProjectCsv
{
    public function __construct(
        private readonly StreamCsvDownload $streamCsvDownload,
        private readonly SanitizeCsvCell $sanitizeCsvCell,
    ) {}

    /** @return list<string> */
    public static function header(): array
    {
        return [__('Project'), __('Person'), __('Tracked')];
    }

    public function handle(HoursByProjectDTO $data, HoursByProjectGroup $group, string $filename): StreamedResponse
    {
        return $this->streamCsvDownload->handle($filename, self::header(), $this->rows($data, $group));
    }

    /** @return Generator<int, list<string>> */
    private function rows(HoursByProjectDTO $data, HoursByProjectGroup $group): Generator
    {
        if ($group === HoursByProjectGroup::Person) {
            foreach ($data->people as $person) {
                foreach ($person['projects'] as $project) {
                    yield $this->row($project['name'], $person['name'], $project['seconds']);
                }
            }

            return;
        }

        foreach ($data->projects as $project) {
            foreach ($project['people'] as $person) {
                yield $this->row($project['name'], $person['name'], $person['seconds']);
            }
        }
    }

    /** @return list<string> */
    private function row(string $project, string $person, int $trackedSeconds): array
    {
        return [
            $this->sanitizeCsvCell->handle($project),
            $this->sanitizeCsvCell->handle($person),
            $this->duration($trackedSeconds),
        ];
    }

    private function duration(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
