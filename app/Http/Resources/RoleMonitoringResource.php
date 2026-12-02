<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleMonitoringResource extends JsonResource
{
    public function __construct(
        Role $resource,
        private readonly ResolveMonitoringSettings $resolver = new ResolveMonitoringSettings(),
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Role $role */
        $role = $this->resource;

        $resolver  = $this->resolver;
        $effective = $resolver->handle($role);
        $inherited = $resolver->handle();
        $override  = $resolver->overrideForRole($role);

        return [
            'id'        => $role->id,
            'name'      => $role->label(),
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
            'inherited' => [
                'screenshotCapture'   => $inherited['screenshotCapture'],
                'blurScreenshots'     => $inherited['blurScreenshots'],
                'screenshotInterval'  => $inherited['screenshotInterval']->value,
                'idleReminder'        => $inherited['idleReminder']->value,
                'usbMonitoring'       => $inherited['usbMonitoring'],
                'gitRemoteMonitoring' => $inherited['gitRemoteMonitoring'],
            ],
        ];
    }
}
