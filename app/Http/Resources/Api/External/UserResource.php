<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OrganizationUser $membership */
        $membership = $this->pivot;

        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'email'          => $this->email,
            'timezone'       => tenant()->resolvedTimezone(),
            'deactivated_at' => $membership->deactivated_at?->toIso8601ZuluString('millisecond'),
            'active'         => $membership->deactivated_at === null,
            'deleted_at'     => null,
        ];
    }
}
