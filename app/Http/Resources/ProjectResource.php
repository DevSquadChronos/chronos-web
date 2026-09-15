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
            'createdAt'   => $this->created_at?->toFormattedDateString(),
            'memberCount' => (int) $this->memberCount,
            'members'     => collect($this->members_preview ?? [])
                ->map(fn(User $user) => [
                    'id'     => $user->id,
                    'name'   => $user->name,
                    'avatar' => $user->avatar,
                ])
                ->all(),
        ];
    }
}
