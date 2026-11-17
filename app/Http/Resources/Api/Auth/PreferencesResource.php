<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\Auth;

use App\Models\MemberPreference;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MemberPreference
 */
class PreferencesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->toPayload();
    }
}
