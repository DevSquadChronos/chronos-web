<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class MemberDetailResource extends JsonResource
{
    public function __construct(
        User $resource,
        private readonly OrganizationUser $membership,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'email'         => $this->email,
            'avatar'        => $this->avatar,
            'role'          => $this->membership->roleSlug(),
            'deactivatedAt' => $this->membership->deactivated_at?->toFormattedDateString(),
        ];
    }
}
