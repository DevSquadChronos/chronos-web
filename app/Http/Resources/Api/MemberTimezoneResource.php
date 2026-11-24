<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The caller's custom timezone, or null when they have none. The desktop app
 * falls back to the computer's own timezone in that case.
 *
 * @mixin User
 */
class MemberTimezoneResource extends JsonResource
{
    /**
     * @return array{custom: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'custom' => in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : null,
        ];
    }
}
