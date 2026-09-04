<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\TrackingSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TrackingSession
 */
class TrackingSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'client_session_id' => $this->client_session_id,
            'task_id'           => $this->task_id,
            'started_at'        => $this->started_at->toIso8601String(),
            'ended_at'          => $this->ended_at?->toIso8601String(),
            'status'            => $this->status->value,
            'duration_seconds'  => $this->duration_seconds,
        ];
    }
}
