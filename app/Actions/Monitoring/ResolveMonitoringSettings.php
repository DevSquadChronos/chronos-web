<?php

declare(strict_types = 1);

namespace App\Actions\Monitoring;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Role;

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
    public function handle(?Role $role = null): array
    {
        $defaults     = self::defaults();
        $organization = MonitoringSetting::forOrganization();
        $roleSetting  = $role instanceof Role ? MonitoringSetting::forRole($role) : null;

        return [
            'screenshotCapture' => $roleSetting->screenshot_capture
                ?? $organization->screenshot_capture
                ?? $defaults['screenshotCapture'],
            'blurScreenshots' => $roleSetting->blur_screenshots
                ?? $organization->blur_screenshots
                ?? $defaults['blurScreenshots'],
            'screenshotInterval' => $roleSetting->screenshot_interval_minutes
                ?? $organization->screenshot_interval_minutes
                ?? $defaults['screenshotInterval'],
            'idleReminder' => $roleSetting->idle_reminder_minutes
                ?? $organization->idle_reminder_minutes
                ?? $defaults['idleReminder'],
            'membersCanDeleteScreenshots' => $organization->members_can_delete_screenshots
                ?? $defaults['membersCanDeleteScreenshots'],
        ];
    }
}
