<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\TaskTemplateTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaskTemplateTask
 */
class TaskTemplateTaskResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'title'       => $this->title,
            'description' => $this->description,
            'createdAt'   => $this->created_at?->toFormattedDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forTask(TaskTemplateTask $task): array
    {
        return new self($task)->resolve();
    }
}
