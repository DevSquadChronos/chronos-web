<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\MonitoringSetting;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleMonitoringResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Role $role */
        $role = $this->resource;

        $effective = new ResolveMonitoringSettings()->handle($role);
        $override  = MonitoringSetting::forRole($role);

        return [
            'id'        => $role->id,
            'name'      => $role->label(),
            'effective' => [
                'screenshotCapture'  => $effective['screenshotCapture'],
                'blurScreenshots'    => $effective['blurScreenshots'],
                'screenshotInterval' => $effective['screenshotInterval']->value,
                'idleReminder'       => $effective['idleReminder']->value,
            ],
            'overrides' => [
                'screenshotCapture'  => $override?->screenshot_capture,
                'blurScreenshots'    => $override?->blur_screenshots,
                'screenshotInterval' => $override?->screenshot_interval_minutes?->value,
                'idleReminder'       => $override?->idle_reminder_minutes?->value,
            ],
        ];
    }
}
