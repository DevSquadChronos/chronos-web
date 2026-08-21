<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class ProjectTaskResource extends JsonResource
{
    public function __construct(Task $resource, private readonly ?User $assignee)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'title'       => $this->title,
            'description' => $this->description,
            'createdAt'   => $this->created_at?->toFormattedDateString(),
            'assignee'    => $this->assignee instanceof User ? [
                'id'     => $this->assignee->id,
                'name'   => $this->assignee->name,
                'avatar' => $this->assignee->avatar,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function forTask(Task $task, ?User $assignee): array
    {
        return new self($task, $assignee)->resolve();
    }
}
