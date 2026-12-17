<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use App\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeEntry
 */
class TimeEntryDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'user'    => ['id' => $this->user_id, 'email' => $this->user ? mb_strtolower($this->user->email) : null],
            'project' => $this->whenLoaded('project', fn() => ['id' => $this->project->id, 'name' => $this->project->name]),
            'task'    => $this->whenLoaded('task', fn() => [
                'id'       => $this->task->id,
                'name'     => $this->task->title,
                'jira_key' => $this->task->jiraKey(),
            ]),
            'started_at'           => $this->started_at->toIso8601ZuluString('millisecond'),
            'ended_at'             => $this->ended_at?->toIso8601ZuluString('millisecond'),
            'tracked_seconds'      => $this->tracked_seconds,
            'captured_seconds'     => $this->captured_seconds,
            'mode'                 => $this->source->value,
            'note'                 => $this->getAttribute('latest_adjustment_reason'),
            'manually_adjusted_at' => $this->manually_adjusted_at?->toIso8601ZuluString('millisecond'),
            'updated_at'           => $this->updated_at?->toIso8601ZuluString('millisecond'),
            'deleted_at'           => $this->when($request->boolean('include_deleted'), fn() => $this->deleted_at?->toIso8601ZuluString('millisecond')),
        ];
    }
}
