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
        return [
            'track_reminder' => [
                'enabled'                => $this->track_reminder_enabled,
                'first_reminder_minutes' => $this->track_reminder_first_reminder_minutes,
            ],
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
