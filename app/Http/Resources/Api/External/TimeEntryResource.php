<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use App\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeEntry
 */
class TimeEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'user_id' => $this->user_id,
            'start'   => $this->started_at->toIso8601ZuluString('millisecond'),
            'end'     => $this->ended_at?->toIso8601ZuluString('millisecond'),
            'seconds' => $this->tracked_seconds,
            'source'  => $this->source,
            'project' => $this->project === null ? null : [
                'id'   => $this->project->id,
                'name' => $this->project->name,
            ],
            'task' => $this->task === null ? null : [
                'id'   => $this->task->id,
                'name' => $this->task->title,
            ],
            'reason' => $this->getAttribute('latest_adjustment_reason'),
        ];
    }
}
