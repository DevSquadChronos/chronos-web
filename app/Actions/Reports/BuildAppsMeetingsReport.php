<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\MeetingTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Http\Resources\Reports\MeetingTimeRowResource;

readonly class BuildAppsMeetingsReport
{
    public function __construct(
        private RankUnproductiveUsage  $rankUnproductiveUsage,
        private BuildMeetingTimeReport $buildMeetingTimeReport,
    ) {}

    /**
     * @return array{
     *     peopleCount: int,
     *     usage: array{available: bool, items: list<array{key: string, kind: string, name: string, seconds: int}>},
     *     meetings: array{available: bool, rows: list<array<string, mixed>>, total: array{meetingSeconds: int, trackedSeconds: int, sharePercent: ?int}},
     * }
     */
    public function handle(ReportQueryDTO $query): array
    {
        $usage   = $this->rankUnproductiveUsage->handle($query->peopleIds, $query->window);
        $meeting = $this->buildMeetingTimeReport->handle($query);

        return [
            'peopleCount' => count($query->peopleIds),
            'usage'       => [
                'available' => !is_null($usage),
                'items'     => $this->rankedUsage($usage ?? []),
            ],
            'meetings' => [
                'available' => !is_null($meeting),
                'rows'      => array_map(fn(MeetingTimeRowDTO $row): array => new MeetingTimeRowResource($row)->resolve(), $meeting->rows ?? []),
                'total'     => [
                    'meetingSeconds' => $meeting->totalMeetingSeconds ?? 0,
                    'trackedSeconds' => $meeting->totalTrackedSeconds ?? 0,
                    'sharePercent'   => $meeting?->totalSharePercent,
                ],
            ],
        ];
    }

    /**
     * @param array<int, array{key: string, kind: 'website'|'application', name: string, seconds: int}> $usage
     * @return list<array{key: string, kind: 'website'|'application', name: string, seconds: int}>
     */
    private function rankedUsage(array $usage): array
    {
        usort($usage, fn(array $firstUsage, array $secondUsage): int => $secondUsage['seconds'] <=> $firstUsage['seconds'] ?: strcmp($firstUsage['name'], $secondUsage['name']));

        return $usage;
    }
}
