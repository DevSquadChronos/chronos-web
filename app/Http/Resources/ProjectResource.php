<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 * @property-read ?int $manager_id
 * @property-read ?string $manager_name
 * @property-read ?string $manager_avatar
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
            'createdAt'   => $this->created_at?->toFormattedDateString(),
            'memberCount' => (int) $this->memberCount,
            'manager'     => $this->manager_name !== null ? [
                'id'     => (int) $this->manager_id,
                'name'   => $this->manager_name,
                'avatar' => $this->manager_avatar,
            ] : null,
            'members' => collect($this->members_preview ?? [])
                ->map(fn(User $user) => [
                    'id'     => $user->id,
                    'name'   => $user->name,
                    'avatar' => $user->avatar,
                ])
                ->all(),
            'progress' => [
                'completed' => 0,
                'total'     => $this->tasks_count ?? 0,
            ],
        ];
    }
}
