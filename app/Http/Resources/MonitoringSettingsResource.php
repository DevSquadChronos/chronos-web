<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Support\Monitoring\ResolvedMonitoringSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ResolvedMonitoringSettings
 */
class MonitoringSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'screenshotCapture'           => $this->screenshotCapture,
            'blurScreenshots'             => $this->blurScreenshots,
            'screenshotInterval'          => $this->screenshotInterval->value,
            'idleReminder'                => $this->idleReminder->value,
            'membersCanDeleteScreenshots' => $this->membersCanDeleteScreenshots,
        ];
    }
}
