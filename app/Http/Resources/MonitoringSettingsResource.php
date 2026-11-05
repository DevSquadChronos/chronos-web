<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MonitoringSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, usbMonitoring: bool, gitRemoteMonitoring: bool, membersCanDeleteScreenshots: bool} $settings */
        $settings = $this->resource;

        return [
            'screenshotCapture'           => $settings['screenshotCapture'],
            'blurScreenshots'             => $settings['blurScreenshots'],
            'screenshotInterval'          => $settings['screenshotInterval']->value,
            'idleReminder'                => $settings['idleReminder']->value,
            'usbMonitoring'               => $settings['usbMonitoring'],
            'gitRemoteMonitoring'         => $settings['gitRemoteMonitoring'],
            'membersCanDeleteScreenshots' => $settings['membersCanDeleteScreenshots'],
        ];
    }
}
