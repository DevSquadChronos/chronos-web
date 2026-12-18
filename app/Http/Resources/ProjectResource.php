<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 * @property-read array<int, User>|null $members_preview
 */
class ProjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'isArchived'  => $this->isArchived(),
            'status'      => $this->isArchived() ? 'archived' : 'active',
            'memberCount' => $this->whenHas('memberCount', fn(mixed $count): int => (int) $count, 0),
            'members'     => collect($this->members_preview ?? [])
                ->map(fn(User $user) => [
                    'id'     => $user->id,
                    'name'   => $user->name,
                    'avatar' => $user->avatar,
                ])
                ->all(),
            'managers' => $this->whenLoaded('managers', fn() => $this->managers
                ->map(fn(User $user) => [
                    'id'     => $user->id,
                    'name'   => $user->name,
                    'avatar' => $user->avatar,
                ])
                ->all()),
            'taskCount'       => $this->whenHas('taskCount', fn() => (int) $this->taskCount),
            'doneTaskCount'   => $this->whenHas('doneTaskCount', fn() => (int) $this->doneTaskCount),
            'progressPercent' => $this->whenHas('taskCount', fn() => (int) $this->taskCount === 0
                ? 0
                : (int) round((int) $this->doneTaskCount / (int) $this->taskCount * 100)),
        ];
    }
}
