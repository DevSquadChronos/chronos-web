<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\OrganizationAllowedDomain;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin OrganizationAllowedDomain
 */
class AllowedDomainResource extends JsonResource
{
    /** @param Collection<string, Role> $roles */
    public function __construct(
        OrganizationAllowedDomain $resource,
        private readonly Collection $roles,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = $this->roles->get($this->default_role);

        return [
            'id'          => $this->id,
            'domain'      => $this->domain,
            'role'        => $role?->label() ?? $this->default_role,
            'permissions' => $this->custom_permissions ?? ($role?->permissionKeys() ?? []),
            'createdAt'   => $this->created_at->toFormattedDateString(),
            'createdBy'   => $this->creator?->name,
        ];
    }
}
