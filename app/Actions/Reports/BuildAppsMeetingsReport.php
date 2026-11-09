<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\MeetingTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Http\Resources\Reports\MeetingTimeRowResource;

class BuildAppsMeetingsReport
{
    private const int TOP_USAGE_LIMIT = 5;

    public function __construct(
        private readonly RankUnproductiveUsage $rankUnproductiveUsage,
        private readonly BuildMeetingTimeReport $buildMeetingTimeReport,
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
                'items'     => $this->topUsage($usage ?? []),
            ],
            'meetings' => [
                'available' => !is_null($meeting),
                'rows'      => array_map(fn(MeetingTimeRowDTO $row) => new MeetingTimeRowResource($row)->resolve(), $meeting->rows ?? []),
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
    private function topUsage(array $usage): array
    {
        usort($usage, fn(array $firstUsage, array $secondUsage) => $secondUsage['seconds'] <=> $firstUsage['seconds'] ?: strcmp($firstUsage['name'], $secondUsage['name']));

        return array_slice($usage, 0, self::TOP_USAGE_LIMIT);
    }
}
