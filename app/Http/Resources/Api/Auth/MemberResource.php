<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'email'    => $this->email,
            'name'     => $this->name,
            'avatar'   => $this->avatar,
            'timezone' => $this->resolvedTimezone(),
        ];
    }
}
