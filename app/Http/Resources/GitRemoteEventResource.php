<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\GitRemoteEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GitRemoteEvent
 */
class GitRemoteEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var GitRemoteEvent $event */
        $event = $this->resource;

        return [
            'id'             => $event->id,
            'action'         => $event->action->value,
            'actionLabel'    => $event->action->label(),
            'repositoryPath' => $event->repository_path,
            'repositoryName' => basename($event->repository_path),
            'remoteName'     => $event->remote_name,
            'url'            => $event->url,
            'previousUrl'    => $event->previous_url,
            'occurredAt'     => $event->occurred_at->utc()->toIso8601String(),
        ];
    }
}
