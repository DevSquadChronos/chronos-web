<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use Illuminate\Validation\Rule;

/**
 * The monitoring settings shared by the organization defaults and the role and member overrides.
 * Each request passes its presence rules: the defaults require every value, overrides accept null to inherit.
 */
trait ValidatesMonitoringSettings
{
    /**
     * @param  array<int, string>  $presenceRules
     * @return array<string, array<int, mixed>>
     */
    protected function monitoringSettingsRules(array $presenceRules): array
    {
        return [
            'screenshot_capture'          => [...$presenceRules, 'boolean'],
            'blur_screenshots'            => [...$presenceRules, 'boolean'],
            'screenshot_interval_minutes' => [...$presenceRules, Rule::enum(ScreenshotInterval::class)],
            'idle_reminder_minutes'       => [...$presenceRules, Rule::enum(IdleReminder::class)],
            'usb_monitoring'              => [...$presenceRules, 'boolean'],
            'git_remote_monitoring'       => [...$presenceRules, 'boolean'],
        ];
    }
}
