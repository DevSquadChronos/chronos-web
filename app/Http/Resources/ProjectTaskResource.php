<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Task
 */
class ProjectTaskResource extends JsonResource
{
    /** @param Collection<int, User> $assignees */
    public function __construct(Task $resource, private readonly Collection $assignees)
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
            'storyPoints' => $this->story_points,
            'createdAt'   => $this->created_at?->toFormattedDateString(),
            'assignees'   => $this->assignees->map(fn(User $assignee) => [
                'id'     => $assignee->id,
                'name'   => $assignee->name,
                'avatar' => $assignee->avatar,
            ])->values()->all(),
        ];
    }

    /**
     * @param Collection<int, User> $assignees
     * @return array<string, mixed>
     */
    public static function forTask(Task $task, Collection $assignees): array
    {
        return new self($task, $assignees)->resolve();
    }
}
