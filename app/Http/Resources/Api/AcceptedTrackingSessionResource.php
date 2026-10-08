<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\DTO\Tracking\TrackingPeriodDTO;
use App\DTO\Tracking\TrackingSessionSyncDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Echoes what the member submitted. Nothing here is a server-side result:
 * the session is recorded after the response is sent.
 *
 * @mixin TrackingSessionSyncDTO
 */
class AcceptedTrackingSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'client_session_id' => $this->clientSessionId,
            'task_id'           => $this->taskId,
            'started_at'        => $this->startedAt->toIso8601String(),
            'status'            => $this->status->value,
            'periods'           => array_map(fn(TrackingPeriodDTO $period): array => [
                'started_at' => $period->startedAt->toIso8601ZuluString('millisecond'),
                'ended_at'   => $period->endedAt?->toIso8601ZuluString('millisecond'),
            ], $this->periods),
        ];
    }
}
