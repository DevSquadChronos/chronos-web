<?php

declare(strict_types = 1);

namespace App\Events;

use App\Models\TrackingCommand;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sent right away, not queued: the assistant waits a few seconds for the
 * desktop app to answer.
 */
class TimerCommandIssued implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly TrackingCommand $command,
        public readonly string $organizationSlug,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("users.{$this->command->user_id}")];
    }

    public function broadcastAs(): string
    {
        return 'timer.command';
    }

    /** @return array{id: int, action: string, taskId: ?int, organization: string, expiresAt: string} */
    public function broadcastWith(): array
    {
        return [
            'id'           => $this->command->id,
            'action'       => $this->command->action->value,
            'taskId'       => $this->command->task_id,
            'organization' => $this->organizationSlug,
            'expiresAt'    => $this->command->expires_at->toIso8601ZuluString(),
        ];
    }
}
