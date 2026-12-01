<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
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
        private readonly ResolveMonitoringSettings $resolver = new ResolveMonitoringSettings(),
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

        $resolver       = $this->resolver;
        $effective      = $resolver->handle($this->role, $member);
        $sources        = $resolver->sources($this->role, $member);
        $inherited      = $resolver->sources($this->role);
        $inheritedValue = $resolver->handle($this->role);
        $override       = $resolver->overrideForUser($member);

        return [
            'effective' => [
                'screenshotCapture'   => $effective['screenshotCapture'],
                'blurScreenshots'     => $effective['blurScreenshots'],
                'screenshotInterval'  => $effective['screenshotInterval']->value,
                'idleReminder'        => $effective['idleReminder']->value,
                'usbMonitoring'       => $effective['usbMonitoring'],
                'gitRemoteMonitoring' => $effective['gitRemoteMonitoring'],
            ],
            'overrides' => [
                'screenshotCapture'   => $override?->screenshot_capture,
                'blurScreenshots'     => $override?->blur_screenshots,
                'screenshotInterval'  => $override?->screenshot_interval_minutes?->value,
                'idleReminder'        => $override?->idle_reminder_minutes?->value,
                'usbMonitoring'       => $override?->usb_monitoring,
                'gitRemoteMonitoring' => $override?->git_remote_monitoring,
            ],
            'sources' => [
                'screenshotCapture'   => $sources['screenshotCapture']->value,
                'blurScreenshots'     => $sources['blurScreenshots']->value,
                'screenshotInterval'  => $sources['screenshotInterval']->value,
                'idleReminder'        => $sources['idleReminder']->value,
                'usbMonitoring'       => $sources['usbMonitoring']->value,
                'gitRemoteMonitoring' => $sources['gitRemoteMonitoring']->value,
            ],
            'inheritedFrom' => [
                'screenshotCapture'   => $inherited['screenshotCapture']->value,
                'blurScreenshots'     => $inherited['blurScreenshots']->value,
                'screenshotInterval'  => $inherited['screenshotInterval']->value,
                'idleReminder'        => $inherited['idleReminder']->value,
                'usbMonitoring'       => $inherited['usbMonitoring']->value,
                'gitRemoteMonitoring' => $inherited['gitRemoteMonitoring']->value,
            ],
            'inherited' => [
                'screenshotCapture'   => $inheritedValue['screenshotCapture'],
                'blurScreenshots'     => $inheritedValue['blurScreenshots'],
                'screenshotInterval'  => $inheritedValue['screenshotInterval']->value,
                'idleReminder'        => $inheritedValue['idleReminder']->value,
                'usbMonitoring'       => $inheritedValue['usbMonitoring'],
                'gitRemoteMonitoring' => $inheritedValue['gitRemoteMonitoring'],
            ],
        ];
    }
}
