<?php

declare(strict_types = 1);

namespace App\DTO\Dashboard;

class TeamPersonStatsDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly string $name,
        public readonly ?string $avatar,
        public readonly bool $isDeactivated,
        public readonly bool $isWorkingNow,
        public readonly int $trackedSeconds,
        public readonly int $manualSeconds,
        public readonly int $idleSeconds,
        public readonly int $meetingSeconds,
        public readonly int $daysAbsent,
    ) {}

    /**
     * @return array{userId: int, name: string, avatar: ?string, isDeactivated: bool, isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}
     */
    public function toArray(): array
    {
        return [
            'userId'         => $this->userId,
            'name'           => $this->name,
            'avatar'         => $this->avatar,
            'isDeactivated'  => $this->isDeactivated,
            'isWorkingNow'   => $this->isWorkingNow,
            'trackedSeconds' => $this->trackedSeconds,
            'manualSeconds'  => $this->manualSeconds,
            'idleSeconds'    => $this->idleSeconds,
            'meetingSeconds' => $this->meetingSeconds,
            'daysAbsent'     => $this->daysAbsent,
        ];
    }
}
