<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeEntry
 */
class TimeEntryRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'startedAt'          => $this->started_at->toIso8601ZuluString('millisecond'),
            'endedAt'            => $this->ended_at?->toIso8601ZuluString('millisecond'),
            'trackedSeconds'     => $this->tracked_seconds + (int) $this->getAttribute('unsynced_seconds'),
            'source'             => $this->source,
            'project'            => $this->whenLoaded('project', fn(Project $project): array => new TimeEntryProjectResource($project)->resolve(), null),
            'task'               => $this->whenLoaded('task', fn(Task $task): array => new TimeEntryTaskResource($task)->resolve(), null),
            'reason'             => $this->getAttribute('latest_adjustment_reason'),
            'changedBy'          => $this->getAttribute('changed_by'),
            'isManuallyAdjusted' => $this->isManuallyAdjusted(),
            'isRunning'          => $this->isRunning(),
            'version'            => $this->updated_at?->toIso8601ZuluString('millisecond'),
        ];
    }
}
