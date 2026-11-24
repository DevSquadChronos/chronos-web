<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The caller's timezone choice next to the organization default, so the desktop
 * app can offer "organization default" and "custom" and show which one applies.
 *
 * @mixin User
 */
class MemberTimezoneResource extends JsonResource
{
    /**
     * @return array{custom: string|null, organization: string, effective: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'custom'       => in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : null,
            'organization' => tenant()->resolvedTimezone(),
            'effective'    => $this->resolvedTimezone(),
        ];
    }
}
