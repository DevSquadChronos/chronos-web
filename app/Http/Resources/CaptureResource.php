<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Screenshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Screenshot
 */
class CaptureResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'displayIndex' => $this->display_index,
            'capturedAt'   => $this->captured_at->toIso8601ZuluString('millisecond'),
            'thumbnailUrl' => $this->disk !== null && $this->path !== null
                ? route('screencasts.show', ['organization' => tenant()->slug, 'screenshot' => $this->id])
                : null,
            'keyboardActivityPercent' => $this->keyboard_activity_percent,
            'mouseActivityPercent'    => $this->mouse_activity_percent,
            'isLowActivity'           => (bool) $this->getAttribute('is_low_activity'),
            'isUnusualActivity'       => (bool) $this->getAttribute('is_unusual_activity'),
            'isIdentical'             => (bool) $this->getAttribute('is_identical'),
        ];
    }
}
