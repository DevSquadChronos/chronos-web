<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrganizationPermission
 */
class MemberPermissionResource extends JsonResource
{
    public function __construct(OrganizationPermission $resource, private readonly ?Role $role)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key'         => $this->value,
            'label'       => (string) __($this->label()),
            'description' => (string) __($this->description()),
            'granted'     => $this->role?->hasPermission($this->resource) ?? false,
        ];
    }
}
