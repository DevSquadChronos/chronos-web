<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'value'              => $this->slug,
            'label'              => $this->label(),
            'isLocked'           => $this->slug === DefaultOrganizationRoles::OWNER,
            'isDefault'          => in_array($this->slug, DefaultOrganizationRoles::builtIn(), true),
            'blockedPermissions' => array_map(
                fn(OrganizationPermission $permission) => $permission->value,
                DefaultOrganizationRoles::blockedPermissions($this->slug)
            ),
            'permissions' => collect(OrganizationPermission::cases())
                ->mapWithKeys(fn(OrganizationPermission $permission) => [
                    $permission->value => $this->hasPermission($permission),
                ])
                ->all(),
        ];
    }
}
