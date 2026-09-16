<?php

declare(strict_types = 1);

namespace App\DTO\Tracking;

use App\Enums\TrackingSessionStatus;
use Carbon\CarbonImmutable;

class TrackingSessionSyncDTO
{
    /** @param array<int, TrackingPeriodDTO> $periods */
    public function __construct(
        public readonly string $clientSessionId,
        public readonly int $taskId,
        public readonly CarbonImmutable $startedAt,
        public readonly TrackingSessionStatus $status,
        public readonly array $periods,
    ) {}

    /**
     * @param array{
     *     client_session_id: string,
     *     task_id: int|string,
     *     started_at: string,
     *     status: string,
     *     periods: array<int, array{started_at: string, ended_at?: ?string}>
     * } $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            $payload['client_session_id'],
            (int) $payload['task_id'],
            CarbonImmutable::parse($payload['started_at']),
            TrackingSessionStatus::from($payload['status']),
            array_map(TrackingPeriodDTO::fromArray(...), array_values($payload['periods'])),
        );
    }

    public function lastPeriod(): TrackingPeriodDTO
    {
        return $this->periods[count($this->periods) - 1];
    }
}
