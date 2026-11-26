<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Screencasts\GenerateCaptureUrl;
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
            'id'                      => $this->id,
            'displayIndex'            => $this->display_index,
            'capturedAt'              => $this->captured_at->toIso8601ZuluString('millisecond'),
            'thumbnailUrl'            => $this->urlFor($this->thumbnail_path ?? $this->path),
            'keyboardActivityPercent' => $this->keyboard_activity_percent,
            'mouseActivityPercent'    => $this->mouse_activity_percent,
            'durationSeconds'         => $this->duration_seconds,
            'keystrokes'              => $this->keystrokes,
            'mouseMovements'          => $this->mouse_movements,
        ];
    }

    /** The signed URL of the original image, for the full-size viewer. */
    public function imageUrl(): ?string
    {
        return $this->urlFor($this->path);
    }

    private function urlFor(?string $path): ?string
    {
        if (is_null($this->disk) || is_null($path)) {
            return null;
        }

        return app(GenerateCaptureUrl::class)->handle($this->disk, $path);
    }
}
