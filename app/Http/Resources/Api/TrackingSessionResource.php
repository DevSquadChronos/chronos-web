<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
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
            'status'            => $this->status->value,
            'duration_seconds'  => $this->duration_seconds,
            'time_entry_id'     => $this->openPeriod?->time_entry_id,
            'periods'           => $this->periods()
                ->orderBy('started_at')
                ->get()
                ->map(fn(TrackingSessionPeriod $period): array => [
                    'started_at'    => $period->started_at->toIso8601ZuluString('millisecond'),
                    'time_entry_id' => $period->time_entry_id,
                ])
                ->all(),
        ];
    }
}
