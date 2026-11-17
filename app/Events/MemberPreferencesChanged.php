<?php

declare(strict_types = 1);

namespace App\Events;

use App\Enums\QueuePriority;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class MemberPreferencesChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param array{preferences: array<string, array<string, bool|int>>, updated_at: string|null} $payload
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $payload,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("users.{$this->userId}")];
    }

    public function broadcastQueue(): string
    {
        return QueuePriority::UrgentNotification->value;
    }

    public function broadcastAs(): string
    {
        return 'member-preferences.changed';
    }

    /** @return array{preferences: array<string, array<string, bool|int>>, updated_at: string|null} */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
