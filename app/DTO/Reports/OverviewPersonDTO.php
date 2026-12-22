<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

use App\Enums\OverviewDayState;
use App\Enums\ReportFlag;

class OverviewPersonDTO
{
    /**
     * @param int $trackedSeconds Everything the person tracked, paid time off included.
     * @param int $workedSeconds Tracked time without paid time off: the base of the idle, meeting and manual shares.
     * @param list<ReportFlag> $flags
     * @param list<array{seconds: int, ptoSeconds: int, state: OverviewDayState}> $days
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly ?string $avatar,
        public readonly ?string $role,
        public readonly int $trackedSeconds,
        public readonly int $workedSeconds,
        public readonly int $idleSeconds,
        public readonly int $meetingSeconds,
        public readonly int $manualSeconds,
        public readonly ?int $activityPercent,
        public readonly int $expectedSeconds,
        public readonly array $flags,
        public readonly array $days,
    ) {}

    public function idlePercent(): int
    {
        return $this->shareOfWorked($this->idleSeconds);
    }

    public function meetingPercent(): int
    {
        return $this->shareOfWorked($this->meetingSeconds);
    }

    public function manualPercent(): int
    {
        return $this->shareOfWorked($this->manualSeconds);
    }

    /**
     * @return array{id: int, name: string, avatar: ?string, role: ?string, trackedSeconds: int, idleSeconds: int, meetingSeconds: int, manualSeconds: int, idlePercent: int, meetingPercent: int, manualPercent: int, activityPercent: ?int, expectedSeconds: int, flags: list<string>, days: list<array{seconds: int, ptoSeconds: int, state: string}>}
     */
    public function toArray(): array
    {
        return [
            'id'              => $this->userId,
            'name'            => $this->name,
            'avatar'          => $this->avatar,
            'role'            => $this->role,
            'trackedSeconds'  => $this->trackedSeconds,
            'idleSeconds'     => $this->idleSeconds,
            'meetingSeconds'  => $this->meetingSeconds,
            'manualSeconds'   => $this->manualSeconds,
            'idlePercent'     => $this->idlePercent(),
            'meetingPercent'  => $this->meetingPercent(),
            'manualPercent'   => $this->manualPercent(),
            'activityPercent' => $this->activityPercent,
            'expectedSeconds' => $this->expectedSeconds,
            'flags'           => array_map(fn(ReportFlag $flag) => $flag->value, $this->flags),
            'days'            => array_map(fn(array $day) => [
                'seconds'    => $day['seconds'],
                'ptoSeconds' => $day['ptoSeconds'],
                'state'      => $day['state']->value,
            ], $this->days),
        ];
    }

    private function shareOfWorked(int $seconds): int
    {
        return $this->workedSeconds > 0 ? (int) round($seconds / $this->workedSeconds * 100) : 0;
    }
}
