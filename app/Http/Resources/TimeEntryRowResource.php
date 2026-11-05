<?php

declare(strict_types = 1);

namespace App\Http\Resources;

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
            'id'             => $this->id,
            'startedAt'      => $this->started_at->toIso8601ZuluString('millisecond'),
            'endedAt'        => $this->ended_at?->toIso8601ZuluString('millisecond'),
            'trackedSeconds' => $this->tracked_seconds + (int) $this->getAttribute('unsynced_seconds'),
            'source'         => $this->source,
            'project'        => $this->project === null ? null : [
                'id'   => $this->project->id,
                'name' => $this->project->name,
            ],
            'task' => $this->task === null ? null : [
                'id'      => $this->task->id,
                'title'   => $this->task->title,
                'isAdHoc' => $this->task->is_ad_hoc,
                'jiraKey' => $this->task->jiraKey(),
            ],
            'reason'             => $this->getAttribute('latest_adjustment_reason'),
            'changedBy'          => $this->getAttribute('changed_by'),
            'isManuallyAdjusted' => $this->isManuallyAdjusted(),
            'isRunning'          => $this->isRunning(),
            'version'            => $this->updated_at?->toIso8601ZuluString('millisecond'),
        ];
    }
}
