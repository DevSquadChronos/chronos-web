<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\TrackingCommand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TrackingCommand
 */
class TrackingCommandResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'action'     => $this->action->value,
            'task_id'    => $this->task_id,
            'status'     => $this->status->value,
            'expires_at' => $this->expires_at->toIso8601ZuluString(),
        ];
    }
}
