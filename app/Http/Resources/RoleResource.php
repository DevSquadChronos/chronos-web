<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\OrganizationPermission;
use App\Models\Role;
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
            'value'       => $this->slug,
            'label'       => $this->label(),
            'permissions' => collect(OrganizationPermission::cases())
                ->mapWithKeys(fn(OrganizationPermission $permission) => [
                    $permission->value => $this->hasPermission($permission),
                ])
                ->all(),
        ];
    }
}
