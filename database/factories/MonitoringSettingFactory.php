<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\MonitoringScope;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonitoringSetting> */
class MonitoringSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $defaults = ResolveMonitoringSettings::defaults();

        return [
            'organization_id'                => fn() => tenant()?->getTenantKey() ?? Organization::factory(),
            'scope_type'                     => MonitoringScope::Organization,
            'scope_id'                       => fn(array $attributes) => $attributes['organization_id'],
            'screenshot_capture'             => $defaults['screenshotCapture'],
            'blur_screenshots'               => $defaults['blurScreenshots'],
            'screenshot_interval_minutes'    => $defaults['screenshotInterval'],
            'idle_reminder_minutes'          => $defaults['idleReminder'],
            'members_can_delete_screenshots' => $defaults['membersCanDeleteScreenshots'],
        ];
    }

    public function withValues(
        bool $screenshotCapture,
        bool $blurScreenshots,
        ScreenshotInterval $screenshotInterval,
        IdleReminder $idleReminder,
        bool $membersCanDeleteScreenshots,
    ): self {
        return $this->state(fn() => [
            'screenshot_capture'             => $screenshotCapture,
            'blur_screenshots'               => $blurScreenshots,
            'screenshot_interval_minutes'    => $screenshotInterval,
            'idle_reminder_minutes'          => $idleReminder,
            'members_can_delete_screenshots' => $membersCanDeleteScreenshots,
        ]);
    }
}
