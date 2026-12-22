<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\TaskTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaskTemplate
 */
class TaskTemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'taskCount'   => $this->whenHas('taskCount', fn(mixed $count): int => (int) $count, 0),
            'createdAt'   => $this->created_at?->toFormattedDateString(),
        ];
    }
}
