<?php

declare(strict_types = 1);

namespace App\Actions\Monitoring;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;

class ResolveMonitoringSettings
{
    /**
     * @return array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, membersCanDeleteScreenshots: bool}
     */
    public static function defaults(): array
    {
        return [
            'screenshotCapture'           => true,
            'blurScreenshots'             => false,
            'screenshotInterval'          => ScreenshotInterval::TenMinutes,
            'idleReminder'                => IdleReminder::FiveMinutes,
            'membersCanDeleteScreenshots' => false,
        ];
    }

    /**
     * @return array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, membersCanDeleteScreenshots: bool}
     */
    public function handle(): array
    {
        $defaults = self::defaults();
        $setting  = MonitoringSetting::forOrganization();

        return [
            'screenshotCapture'           => $setting->screenshot_capture ?? $defaults['screenshotCapture'],
            'blurScreenshots'             => $setting->blur_screenshots ?? $defaults['blurScreenshots'],
            'screenshotInterval'          => $setting->screenshot_interval_minutes ?? $defaults['screenshotInterval'],
            'idleReminder'                => $setting->idle_reminder_minutes ?? $defaults['idleReminder'],
            'membersCanDeleteScreenshots' => $setting->members_can_delete_screenshots ?? $defaults['membersCanDeleteScreenshots'],
        ];
    }
}
