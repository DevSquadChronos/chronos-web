<?php

declare(strict_types = 1);

namespace App\Events;

use App\Enums\QueuePriority;
use App\Enums\TimeEntryAdjustmentAction;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class TimeEntryChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $userId,
        public readonly string $organizationSlug,
        public readonly TimeEntryAdjustmentAction $action,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("App.Models.User.{$this->userId}")];
    }

    public function broadcastQueue(): string
    {
        return QueuePriority::UrgentNotification->value;
    }

    public function broadcastAs(): string
    {
        return 'time-entry.changed';
    }

    /** @return array{action: string, organization: string} */
    public function broadcastWith(): array
    {
        return [
            'action'       => $this->action->value,
            'organization' => $this->organizationSlug,
        ];
    }
}
