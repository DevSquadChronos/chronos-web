<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\OrganizationInvitation;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin OrganizationInvitation
 */
class PendingInvitationResource extends JsonResource
{
    /** @param Collection<string, Role> $roles */
    public function __construct(
        OrganizationInvitation $resource,
        private readonly Collection $roles,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = $this->roles->get($this->role);

        return [
            'id'          => $this->id,
            'email'       => $this->email,
            'role'        => $role?->label() ?? $this->role,
            'permissions' => $this->custom_permissions ?? ($role?->permissionKeys() ?? []),
            'invitedBy'   => $this->inviter->name,
            'createdAt'   => $this->created_at->toFormattedDateString(),
            'status'      => $this->isExpired() ? 'expired' : 'pending',
            'expiresAt'   => $this->expires_at->toFormattedDateString(),
        ];
    }
}
