<?php

declare(strict_types = 1);

namespace App\Events;

use App\Enums\QueuePriority;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Where a Time Doctor import stands, pushed to the admins watching the integration page. The payload carries only the
 * live numbers: the skipped and failed lists can outgrow the Reverb message limit, so the page loads them itself once
 * the import is over.
 */
class TimeDoctorImportProgressed implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param array{
     *     state: string|null,
     *     phase: string|null,
     *     progress: int,
     *     processedJobs: int,
     *     totalJobs: int,
     *     failedJobs: int,
     *     summary: list<array{entity: string, created: int, updated: int, skipped: int, failed: int}>
     * } $progress
     */
    public function __construct(
        public readonly int $organizationId,
        public readonly array $progress,
    ) {}

    public static function channelNameFor(int $organizationId): string
    {
        return "organizations.{$organizationId}.time-doctor.progress";
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::channelNameFor($this->organizationId))];
    }

    public function broadcastQueue(): string
    {
        return QueuePriority::UrgentNotification->value;
    }

    public function broadcastAs(): string
    {
        return 'time-doctor.import.progressed';
    }

    /**
     * @return array{
     *     state: string|null,
     *     phase: string|null,
     *     progress: int,
     *     processedJobs: int,
     *     totalJobs: int,
     *     failedJobs: int,
     *     summary: list<array{entity: string, created: int, updated: int, skipped: int, failed: int}>
     * }
     */
    public function broadcastWith(): array
    {
        return $this->progress;
    }
}
