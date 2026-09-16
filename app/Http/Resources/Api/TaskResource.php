<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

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
            'id'      => $this->id,
            'title'   => $this->title,
            'project' => [
                'id'   => $this->project_id,
                'name' => $this->getAttribute('project_name'),
            ],
            'tracked_seconds_today' => (int) $this->getAttribute('tracked_seconds_today'),
        ];
    }
}
