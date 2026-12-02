<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class ProjectTaskResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'title'          => $this->title,
            'description'    => $this->description,
            'jiraKey'        => $this->jiraKey(),
            'storyPoints'    => $this->story_points,
            'trackedSeconds' => (int) $this->getAttribute('tracked_seconds'),
            'createdAt'      => $this->created_at?->toFormattedDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forTask(Task $task): array
    {
        return new self($task)->resolve();
    }
}
