<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\OrganizationPermission;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin OrganizationPermission
 */
class MemberPermissionResource extends JsonResource
{
    /** @param Collection<string, OrganizationUserPermissionOverride> $overrides */
    public function __construct(
        OrganizationPermission $resource,
        private readonly ?Role $role,
        private readonly Collection $overrides,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $override = $this->overrides->get($this->value);

        return [
            'key'         => $this->value,
            'label'       => $this->label(),
            'description' => $this->description(),
            'granted'     => $override !== null ? $override->granted : ($this->role?->hasPermission($this->resource) ?? false),
            'overridden'  => $override !== null,
        ];
    }
}
