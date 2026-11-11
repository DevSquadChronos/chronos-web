<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Screenshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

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
                ? Storage::disk($this->disk)->temporaryUrl($this->path, now()->addHour())
                : null,
            'keyboardActivityPercent' => $this->keyboard_activity_percent,
            'mouseActivityPercent'    => $this->mouse_activity_percent,
            'durationSeconds'         => $this->duration_seconds,
            'keystrokes'              => $this->keystrokes,
            'mouseMovements'          => $this->mouse_movements,
        ];
    }
}
