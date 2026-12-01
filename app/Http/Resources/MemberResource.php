<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Organization;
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
    /** @param Collection<int, Role> $roles */
    public function __construct(
        User $resource,
        private readonly Collection $roles,
        private readonly User $actor,
        private readonly Organization $organization,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = $this->roles->get($this->pivot->role_id);

        if ($role instanceof Role) {
            $this->pivot->setRelation('role', $role);
        }

        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'email'         => $this->email,
            'avatar'        => $this->avatar,
            'role'          => $role?->label(),
            'permissions'   => $role?->permissionKeys() ?? [],
            'canView'       => $this->actor->can('viewMemberDetail', [$this->organization, $this->pivot]),
            'canDeactivate' => $this->actor->can('deactivateMember', [$this->organization, $this->pivot]),
            'joinedAt'      => $this->pivot->created_at?->toFormattedDateString(),
            'deactivatedAt' => $this->pivot->deactivated_at?->toFormattedDateString(),
        ];
    }
}
