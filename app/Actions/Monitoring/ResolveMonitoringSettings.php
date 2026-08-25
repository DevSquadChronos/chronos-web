<?php

declare(strict_types = 1);

namespace App\Actions\Monitoring;

use App\Models\MonitoringSetting;
use App\Models\Role;
use App\Support\Monitoring\ResolvedMonitoringSettings;

class ResolveMonitoringSettings
{
    public function handle(?Role $role = null): ResolvedMonitoringSettings
    {
        $defaults     = ResolvedMonitoringSettings::defaults();
        $organization = MonitoringSetting::forOrganization();
        $roleSetting  = $role instanceof Role ? MonitoringSetting::forRole($role) : null;

        return new ResolvedMonitoringSettings(
            screenshotCapture: $roleSetting->screenshot_capture
                ?? $organization->screenshot_capture
                ?? $defaults->screenshotCapture,
            blurScreenshots: $roleSetting->blur_screenshots
                ?? $organization->blur_screenshots
                ?? $defaults->blurScreenshots,
            screenshotInterval: $roleSetting->screenshot_interval_minutes
                ?? $organization->screenshot_interval_minutes
                ?? $defaults->screenshotInterval,
            idleReminder: $roleSetting->idle_reminder_minutes
                ?? $organization->idle_reminder_minutes
                ?? $defaults->idleReminder,
            membersCanDeleteScreenshots: $organization->members_can_delete_screenshots
                ?? $defaults->membersCanDeleteScreenshots,
        );
    }
}
