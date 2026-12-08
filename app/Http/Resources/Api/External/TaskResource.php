<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'project_id' => $this->project_id,
            'name'       => $this->title,
            'jira_key'   => $this->jiraKey(),
            'status'     => null,
            'active'     => !$this->project->isArchived(),
            'is_ad_hoc'  => $this->is_ad_hoc,
            'updated_at' => $this->updated_at?->toIso8601ZuluString('millisecond'),
        ];
    }
}
