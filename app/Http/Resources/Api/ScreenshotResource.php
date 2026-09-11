<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\Screenshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Screenshot
 */
class ScreenshotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'captured_at'     => $this->captured_at->toIso8601String(),
            'displayIndex'    => $this->display_index,
            'activityPercent' => $this->activity_percent,
        ];
    }
}
