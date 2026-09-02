<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Organization;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin User
 */
class MemberResource extends JsonResource
{
    /**
     * @param Collection<string, Role> $roles
     * @param Collection<int, OrganizationUserPermissionOverride> $overrides
     */
    public function __construct(
        User $resource,
        private readonly Collection $roles,
        private readonly User $actor,
        private readonly Organization $organization,
        private readonly Collection $overrides,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = $this->roles->get($this->pivot->role);

        $permissions = $role?->permissionKeys() ?? [];

        foreach ($this->overrides as $override) {
            $value = $override->permission->value;

            if ($override->granted) {
                if (!in_array($value, $permissions, true)) {
                    $permissions[] = $value;
                }

                continue;
            }

            $permissions = array_values(array_diff($permissions, [$value]));
        }

        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'email'         => $this->email,
            'avatar'        => $this->avatar,
            'role'          => $role?->label() ?? $this->pivot->role,
            'permissions'   => $permissions,
            'canView'       => $this->actor->can('viewMemberDetail', [$this->organization, $this->pivot]),
            'canDeactivate' => $this->actor->can('deactivateMember', [$this->organization, $this->pivot]),
            'joinedAt'      => $this->pivot->created_at?->toFormattedDateString(),
            'deactivatedAt' => $this->pivot->deactivated_at?->toFormattedDateString(),
        ];
    }
}
