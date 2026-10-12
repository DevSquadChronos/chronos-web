<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\MonitoringSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class MemberMonitoringResource extends JsonResource
{
    public function __construct(
        User $resource,
        private readonly ?Role $role,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $member */
        $member = $this->resource;

        $resolver       = new ResolveMonitoringSettings();
        $effective      = $resolver->handle($this->role, $member);
        $sources        = $resolver->sources($this->role, $member);
        $inherited      = $resolver->sources($this->role);
        $inheritedValue = $resolver->handle($this->role);
        $override       = MonitoringSetting::forUser($member);

        return [
            'effective' => [
                'screenshotCapture'  => $effective['screenshotCapture'],
                'blurScreenshots'    => $effective['blurScreenshots'],
                'screenshotInterval' => $effective['screenshotInterval']->value,
                'idleReminder'       => $effective['idleReminder']->value,
                'usbMonitoring'      => $effective['usbMonitoring'],
            ],
            'overrides' => [
                'screenshotCapture'  => $override?->screenshot_capture,
                'blurScreenshots'    => $override?->blur_screenshots,
                'screenshotInterval' => $override?->screenshot_interval_minutes?->value,
                'idleReminder'       => $override?->idle_reminder_minutes?->value,
                'usbMonitoring'      => $override?->usb_monitoring,
            ],
            'sources' => [
                'screenshotCapture'  => $sources['screenshotCapture']->value,
                'blurScreenshots'    => $sources['blurScreenshots']->value,
                'screenshotInterval' => $sources['screenshotInterval']->value,
                'idleReminder'       => $sources['idleReminder']->value,
                'usbMonitoring'      => $sources['usbMonitoring']->value,
            ],
            'inheritedFrom' => [
                'screenshotCapture'  => $inherited['screenshotCapture']->value,
                'blurScreenshots'    => $inherited['blurScreenshots']->value,
                'screenshotInterval' => $inherited['screenshotInterval']->value,
                'idleReminder'       => $inherited['idleReminder']->value,
                'usbMonitoring'      => $inherited['usbMonitoring']->value,
            ],
            'inherited' => [
                'screenshotCapture'  => $inheritedValue['screenshotCapture'],
                'blurScreenshots'    => $inheritedValue['blurScreenshots'],
                'screenshotInterval' => $inheritedValue['screenshotInterval']->value,
                'idleReminder'       => $inheritedValue['idleReminder']->value,
                'usbMonitoring'      => $inheritedValue['usbMonitoring'],
            ],
        ];
    }
}
