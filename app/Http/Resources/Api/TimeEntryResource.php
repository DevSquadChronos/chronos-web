<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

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
            'id'              => $this->id,
            'started_at'      => $this->started_at->toIso8601ZuluString('millisecond'),
            'ended_at'        => $this->ended_at?->toIso8601ZuluString('millisecond'),
            'tracked_seconds' => $this->tracked_seconds,
            'version'         => $this->updated_at?->toIso8601ZuluString('millisecond'),
            'project'         => [
                'id'   => $this->project->id,
                'name' => $this->project->name,
            ],
            'task' => $this->task === null ? null : [
                'id'    => $this->task->id,
                'title' => $this->task->title,
            ],
        ];
    }
}
