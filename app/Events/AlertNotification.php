<?php

declare(strict_types = 1);

namespace App\Events;

use App\Enums\AlertNotificationKind;
use App\Enums\QueuePriority;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class AlertNotification implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(
        public readonly int $recipientId,
        public readonly string $id,
        public readonly AlertNotificationKind $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly string $organizationSlug,
        public readonly ?int $taskId = null,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("users.{$this->recipientId}")];
    }

    public function broadcastQueue(): string
    {
        return QueuePriority::UrgentNotification->value;
    }

    public function broadcastAs(): string
    {
        return 'alert.notification';
    }

    /**
     * @return array{id: string, kind: string, title: string, body: string, organizationSlug: string, taskId?: int}
     */
    public function broadcastWith(): array
    {
        $payload = [
            'id'               => $this->id,
            'kind'             => $this->kind->value,
            'title'            => $this->title,
            'body'             => $this->body,
            'organizationSlug' => $this->organizationSlug,
        ];

        if ($this->kind->hasTask() && $this->taskId !== null) {
            $payload['taskId'] = $this->taskId;
        }

        return $payload;
    }
}
