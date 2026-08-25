<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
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
            'createdAt'   => $this->created_at?->toFormattedDateString(),
            'memberCount' => (int) $this->memberCount,
        ];
    }
}
