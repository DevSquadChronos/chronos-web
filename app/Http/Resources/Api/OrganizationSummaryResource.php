<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Organization
 */
class OrganizationSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'slug'       => $this->slug,
            'name'       => $this->name,
            'timezone'   => $this->resolvedTimezone(),
            'role'       => $this->pivot->roleSlug(),
            'is_current' => $this->id === $request->user()?->current_organization_id,
        ];
    }
}
