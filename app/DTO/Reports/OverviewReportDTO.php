<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

use App\Enums\ReportFlag;

class OverviewReportDTO
{
    /**
     * @param list<array{date: string, isWeekend: bool}> $days
     * @param list<OverviewPersonDTO> $people
     */
    public function __construct(
        public readonly array $days,
        public readonly array $people,
        public readonly ?int $activityPercent,
    ) {}

    /**
     * @return array{
     *     days: list<array{date: string, isWeekend: bool}>,
     *     people: list<array<string, mixed>>,
     *     totals: array{trackedSeconds: int, idleSeconds: int, meetingSeconds: int, manualSeconds: int, idlePercent: int, meetingPercent: int, manualPercent: int, activityPercent: ?int, belowCount: int, aboveCount: int, flaggedCount: int},
     * }
     */
    public function toArray(): array
    {
        $trackedSeconds = $this->sum(fn(OverviewPersonDTO $person) => $person->trackedSeconds);
        $workedSeconds  = $this->sum(fn(OverviewPersonDTO $person) => $person->workedSeconds);
        $idleSeconds    = $this->sum(fn(OverviewPersonDTO $person) => $person->idleSeconds);
        $meetingSeconds = $this->sum(fn(OverviewPersonDTO $person) => $person->meetingSeconds);
        $manualSeconds  = $this->sum(fn(OverviewPersonDTO $person) => $person->manualSeconds);

        return [
            'days'   => $this->days,
            'people' => array_map(fn(OverviewPersonDTO $person) => $person->toArray(), $this->people),
            'totals' => [
                'trackedSeconds'  => $trackedSeconds,
                'idleSeconds'     => $idleSeconds,
                'meetingSeconds'  => $meetingSeconds,
                'manualSeconds'   => $manualSeconds,
                'idlePercent'     => $this->percentOf($idleSeconds, $workedSeconds),
                'meetingPercent'  => $this->percentOf($meetingSeconds, $workedSeconds),
                'manualPercent'   => $this->percentOf($manualSeconds, $workedSeconds),
                'activityPercent' => $this->activityPercent,
                'belowCount'      => $this->sum(fn(OverviewPersonDTO $person) => (int) in_array(ReportFlag::BelowExpected, $person->flags, true)),
                'aboveCount'      => $this->sum(fn(OverviewPersonDTO $person) => (int) in_array(ReportFlag::AboveExpected, $person->flags, true)),
                'flaggedCount'    => $this->sum(fn(OverviewPersonDTO $person) => (int) ($person->flags !== [])),
            ],
        ];
    }

    /** @param callable(OverviewPersonDTO): int $value */
    private function sum(callable $value): int
    {
        return array_sum(array_map($value, $this->people));
    }

    private function percentOf(int $seconds, int $totalSeconds): int
    {
        return $totalSeconds > 0 ? (int) round($seconds / $totalSeconds * 100) : 0;
    }
}
