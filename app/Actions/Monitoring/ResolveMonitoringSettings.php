<?php

declare(strict_types = 1);

namespace App\Actions\Monitoring;

use App\Models\MonitoringSetting;
use App\Support\Monitoring\ResolvedMonitoringSettings;

class ResolveMonitoringSettings
{
    public function handle(): ResolvedMonitoringSettings
    {
        $defaults = ResolvedMonitoringSettings::defaults();
        $setting  = MonitoringSetting::forOrganization();

        return new ResolvedMonitoringSettings(
            screenshotCapture: $setting->screenshot_capture ?? $defaults->screenshotCapture,
            blurScreenshots: $setting->blur_screenshots ?? $defaults->blurScreenshots,
            screenshotInterval: $setting->screenshot_interval_minutes ?? $defaults->screenshotInterval,
            idleReminder: $setting->idle_reminder_minutes ?? $defaults->idleReminder,
            membersCanDeleteScreenshots: $setting->members_can_delete_screenshots ?? $defaults->membersCanDeleteScreenshots,
        );
    }
}
